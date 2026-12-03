<?php

declare(strict_types=1);

use App\Domain\Email\Actions\CheckEmailDomain;
use App\Domain\Email\Models\EmailDomain;
use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Email\Models\EmailMessageDetail;
use App\Domain\Email\Support\EmailContent;
use App\Domain\Email\Support\EmailDispatcher;
use App\Domain\Email\Support\EmailTransportFactory;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Contracts\DnsResolver;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/** Records every transport the SMTP driver builds, with the config it was built from. */
final class RecordingTransports extends EmailTransportFactory
{
    /** @var list<array{config: array<string, mixed>, message: RawMessage}> */
    public array $sent = [];

    public function make(array $config): TransportInterface
    {
        $log = &$this->sent;

        return new class($config, $log) implements TransportInterface
        {
            /** @param array<string, mixed> $config */
            public function __construct(private readonly array $config, private array &$log) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
            {
                $this->log[] = ['config' => $this->config, 'message' => $message];

                return new SentMessage($message, $envelope ?? Envelope::create($message));
            }

            public function __toString(): string
            {
                return 'recording://';
            }
        };
    }
}

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    $this->transports = new RecordingTransports;
    $this->app->instance(EmailTransportFactory::class, $this->transports);
    $this->app->instance(DnsResolver::class, new class implements DnsResolver
    {
        /** @var array<string, list<string>> */
        public array $txt = [];

        /** @var array<string, list<string>> */
        public array $cname = [];

        /** @var array<string, list<string>> */
        public array $mx = [];

        public function txt(string $host): array
        {
            return $this->txt[$host] ?? [];
        }

        public function mx(string $host): array
        {
            return $this->mx[$host] ?? [];
        }

        public function cname(string $host): array
        {
            return $this->cname[$host] ?? [];
        }
    });
});

function emailSetup(Tenant $tenant, string $driver = 'log', array $config = [], array $credentials = [], string $domain = 'clinic.example'): array
{
    return resolve(CurrentTenant::class)->runAs($tenant, function () use ($driver, $config, $credentials, $domain): array {
        $provider = ChannelProvider::factory()->email($driver, $config, $credentials)->create();
        $d = EmailDomain::factory()->create(['domain' => $domain, 'provider_id' => $provider->id]);
        $identity = EmailIdentity::factory()->create(['domain_id' => $d->id, 'from_name' => 'Front desk', 'from_email' => 'desk@'.$domain]);
        $person = Person::factory()->create(['first_name' => 'Ann', 'email' => 'ann@example.net']);

        return [$provider, $identity, $person];
    });
}

function queueEmail(Tenant $tenant, Person $person, array $extra = []): Message
{
    return resolve(CurrentTenant::class)->runAs($tenant, fn (): Message => resolve(QueueMessage::class)->handle([
        'channel' => 'email', 'person' => $person, 'subject' => 'Hello {{person.first_name}}', 'body' => 'Your glasses are ready, {{person.first_name}}.',
        'category' => 'reminder', 'source_type' => 'test', ...$extra,
    ]));
}

it('sends an email through the log driver and stores the rendered body outside the database', function (): void {
    [, , $person] = emailSetup($this->tenant, 'log', ['mark_delivered' => true]);
    $person->forceFill(['last_name' => 'Otieno & <Sons>'])->save();

    $message = queueEmail($this->tenant, $person, ['html' => '<p>Hi {{person.first_name}} & <b>{{person.last_name}}</b></p>']);

    $message = Message::acrossTenants()->findOrFail($message->id);
    expect($message->channel)->toBe('email')->and($message->status)->toBe('delivered')->and($message->sender_id)->toBeNull();
    $detail = EmailMessageDetail::acrossTenants()->where('message_id', $message->id)->sole();
    expect($detail->to)->toBe('ann@example.net')->and($detail->subject)->toBe('Hello Ann')->and($detail->from_email)->toBe('desk@clinic.example');
    $html = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): string => resolve(EmailContent::class)->html($detail));
    expect($html)->toBe('<p>Hi Ann & <b>Otieno &amp; &lt;Sons&gt;</b></p>');
});

it('skips email without an address, without a sender, or without consent', function (): void {
    [, $identity, $person] = emailSetup($this->tenant);
    $noAddress = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Person::factory()->create(['email' => null]));

    expect(queueEmail($this->tenant, $noAddress))->status->toBe('skipped')->skip_reason->toBe('invalid_address');

    $this->actingAs($this->owner)->post("/t/eye/people/{$person->id}/consent", ['category' => 'reminder', 'granted' => false, 'channel' => 'email']);
    expect(queueEmail($this->tenant, $person))->status->toBe('skipped')->skip_reason->toBe('opted_out');

    $other = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Person::factory()->create(['email' => 'ben@example.net']));
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => $identity->delete());
    expect(queueEmail($this->tenant, $other))->status->toBe('skipped')->skip_reason->toBe('no_sender');
});

it('builds the SMTP transport from each workspace\'s own settings and never mixes them up', function (): void {
    $other = Tenant::factory()->create(['slug' => 'salon']);
    [, , $a] = emailSetup($this->tenant, 'smtp', ['host' => 'mail.clinic.example', 'port' => 587], ['username' => 'clinic', 'password' => 'clinic-secret']);
    [, , $b] = emailSetup($other, 'smtp', ['host' => 'mail.salon.example', 'port' => 465, 'encryption' => 'ssl'], ['username' => 'salon', 'password' => 'salon-secret'], 'salon.example');

    queueEmail($this->tenant, $a);
    queueEmail($other, $b);

    expect($this->transports->sent)->toHaveCount(2);
    [$first, $second] = $this->transports->sent;
    expect($first['config'])->toMatchArray(['host' => 'mail.clinic.example', 'username' => 'clinic', 'password' => 'clinic-secret', 'scheme' => 'smtp'])
        ->and($second['config'])->toMatchArray(['host' => 'mail.salon.example', 'username' => 'salon', 'password' => 'salon-secret', 'scheme' => 'smtps'])
        ->and($first['message']->toString())->toContain('desk@clinic.example')->not->toContain('salon')
        ->and($second['message']->toString())->toContain('desk@salon.example');
    expect(Message::acrossTenants()->where('status', 'sent')->count())->toBe(2);
});

it('sends through Postmark and retries when the API is busy', function (): void {
    [, , $person] = emailSetup($this->tenant, 'postmark', [], ['server_token' => 'pm-token']);
    Http::fake(['api.postmarkapp.com/email' => Http::sequence()->push(['Message' => 'busy'], 503)->push(['MessageID' => 'pm-1', 'ErrorCode' => 0], 200)]);

    $message = queueEmail($this->tenant, $person);
    $message = Message::acrossTenants()->findOrFail($message->id);
    expect($message->status)->toBeIn(['queued', 'scheduled'])->and($message->attempts)->toBe(1);

    $this->travel(10)->minutes();
    resolve(EmailDispatcher::class)->run();

    $message->refresh();
    expect($message->status)->toBe('sent')->and($message->provider_message_id)->toBe('pm-1');
    Http::assertSent(fn (Request $r): bool => $r->hasHeader('X-Postmark-Server-Token', 'pm-token') && $r['To'] === 'ann@example.net' && $r['Subject'] === 'Hello Ann');
});

it('fails permanently when the API rejects the email', function (): void {
    [, , $person] = emailSetup($this->tenant, 'resend', [], ['api_key' => 're-key']);
    Http::fake(['api.resend.com/emails' => Http::response(['message' => 'domain not verified'], 422)]);

    $message = Message::acrossTenants()->findOrFail(queueEmail($this->tenant, $person)->id);

    expect($message->status)->toBe('failed')->and($message->attempts)->toBe(1);
});

it('checks the DNS records of a sending domain', function (): void {
    [$provider] = emailSetup($this->tenant, 'postmark', ['spf_include' => 'spf.mtasv.net', 'dkim_selector' => 'pm', 'return_path_host' => 'pm-bounces', 'return_path_target' => 'pm.mtasv.net']);
    $dns = resolve(DnsResolver::class);
    $dns->txt['clinic.example'] = ['v=spf1 include:spf.mtasv.net ~all'];
    $dns->txt['pm._domainkey.clinic.example'] = ['k=rsa; p=MIGf'];
    $dns->cname['pm-bounces.clinic.example'] = ['pm.mtasv.net'];

    $domain = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(CheckEmailDomain::class)->handle(EmailDomain::query()->sole()));
    expect($domain->spf_status)->toBe('verified')->and($domain->dkim_status)->toBe('verified')
        ->and($domain->return_path_status)->toBe('verified')->and($domain->dmarc_status)->toBe('missing')
        ->and($domain->verified_at)->toBeNull()
        ->and(collect($domain->verification_records)->firstWhere('purpose', 'dmarc')['value'])->toStartWith('v=DMARC1');

    $dns->txt['_dmarc.clinic.example'] = ['v=DMARC1; p=quarantine'];
    $this->actingAs($this->owner)->post("/t/eye/email/domains/{$domain->id}/check")->assertRedirect();
    expect($domain->refresh()->verified_at)->not->toBeNull();
    expect($provider->id)->not->toBeEmpty();
});

it('flags a second SPF record as invalid and re-checks stale domains on schedule', function (): void {
    emailSetup($this->tenant, 'log', ['spf_include' => 'spf.example']);
    resolve(DnsResolver::class)->txt['clinic.example'] = ['v=spf1 include:spf.example ~all', 'v=spf1 -all'];

    $this->artisan('remindwise:email-domains-check')->assertSuccessful();
    $domain = EmailDomain::acrossTenants()->sole();
    expect($domain->spf_status)->toBe('invalid')->and($domain->last_checked_at)->not->toBeNull();

    $checkedAt = $domain->last_checked_at;
    $this->travel(1)->hours();
    $this->artisan('remindwise:email-domains-check')->assertSuccessful();
    expect($domain->refresh()->last_checked_at->equalTo($checkedAt))->toBeTrue();

    $this->travel(6)->hours();
    $this->artisan('remindwise:email-domains-check')->assertSuccessful();
    expect($domain->refresh()->last_checked_at->greaterThan($checkedAt))->toBeTrue();
});

it('manages providers, domains and senders from the email page', function (): void {
    $this->actingAs($this->owner)->get('/t/eye/email')->assertOk()
        ->assertInertia(fn ($page) => $page->component('messaging/email')->has('drivers')->where('providers', []));

    $this->post('/t/eye/email/providers', ['driver_key' => 'smtp', 'name' => 'Office mail', 'credentials' => ['username' => 'u', 'password' => 'p'], 'config' => ['host' => 'mail.clinic.example', 'port' => 587, 'encryption' => 'tls'], 'is_active' => true, 'is_default' => true])
        ->assertSessionHasNoErrors();
    $provider = ChannelProvider::acrossTenants()->where('channel', 'email')->sole();
    expect($provider->credentials)->toBe(['username' => 'u', 'password' => 'p']);

    $this->put("/t/eye/email/providers/{$provider->id}", ['driver_key' => 'smtp', 'name' => 'Office mail', 'credentials' => ['username' => 'u2', 'password' => ''], 'config' => ['host' => 'mail.clinic.example', 'port' => 465, 'encryption' => 'ssl'], 'is_active' => true, 'is_default' => true])
        ->assertSessionHasNoErrors();
    expect($provider->refresh()->credentials)->toBe(['username' => 'u2', 'password' => 'p'])->and($provider->config['port'])->toBe(465);

    $this->post('/t/eye/email/domains', ['domain' => 'Clinic.Example', 'provider_id' => $provider->id])->assertSessionHasNoErrors();
    $this->post('/t/eye/email/domains', ['domain' => 'clinic.example', 'provider_id' => $provider->id])->assertSessionHasErrors('domain');
    $this->post('/t/eye/email/domains', ['domain' => 'not a domain'])->assertSessionHasErrors('domain');
    $domain = EmailDomain::acrossTenants()->sole();
    expect($domain->domain)->toBe('clinic.example')->and($domain->last_checked_at)->not->toBeNull();

    $this->post('/t/eye/email/identities', ['domain_id' => $domain->id, 'from_name' => 'Front desk', 'from_email' => 'desk@elsewhere.example', 'categories_allowed' => [], 'is_default' => true])
        ->assertSessionHasErrors('from_email');
    $this->post('/t/eye/email/identities', ['domain_id' => $domain->id, 'from_name' => 'Front desk', 'from_email' => 'Desk@Clinic.example', 'categories_allowed' => ['reminder'], 'is_default' => true])
        ->assertSessionHasNoErrors();
    expect(EmailIdentity::acrossTenants()->sole()->from_email)->toBe('desk@clinic.example');

    $this->delete("/t/eye/email/domains/{$domain->id}")->assertSessionHasNoErrors();
    expect(EmailDomain::acrossTenants()->count())->toBe(0)->and(EmailIdentity::acrossTenants()->count())->toBe(0);
});

it('sends a test email from the provider page', function (): void {
    emailSetup($this->tenant, 'log', ['mark_delivered' => true]);
    $provider = ChannelProvider::acrossTenants()->where('channel', 'email')->sole();

    $this->actingAs($this->owner)->post("/t/eye/email/providers/{$provider->id}/send-test", ['to' => 'owner@example.net', 'subject' => 'Test', 'text' => 'It works'])
        ->assertSessionHasNoErrors();

    expect(EmailMessageDetail::acrossTenants()->sole()->to)->toBe('owner@example.net')
        ->and(Message::acrossTenants()->sole()->status)->toBe('delivered');
});

it('keeps email setup to people who manage providers, inside their own workspace', function (): void {
    $staff = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($staff)->get('/t/eye/email')->assertForbidden();
    $this->actingAs($staff)->post('/t/eye/email/domains', ['domain' => 'clinic.example'])->assertForbidden();

    $other = Tenant::factory()->create(['slug' => 'salon']);
    [$foreignProvider, $foreignIdentity] = emailSetup($other, 'log', [], [], 'salon.example');
    $this->actingAs($this->owner)->delete("/t/eye/email/providers/{$foreignProvider->id}")->assertNotFound();
    $this->actingAs($this->owner)->delete("/t/eye/email/identities/{$foreignIdentity->id}")->assertNotFound();
    $this->post('/t/eye/email/domains', ['domain' => 'salon.example'])->assertSessionHasNoErrors();
    expect(EmailDomain::acrossTenants()->where('domain', 'salon.example')->count())->toBe(2);
});
