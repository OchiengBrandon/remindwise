<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Crypto\BlindIndex;
use Database\Seeders\Core\CoreSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    $this->run = fn (Closure $fn): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $fn);

    [$this->ann, $this->ben, $this->cy] = ($this->run)(function (): array {
        ChannelProvider::factory()->create();

        return [
            Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'A', 'phone_primary' => '+254711000001']),
            Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'B', 'phone_primary' => '+254711000002']),
            Person::factory()->create(['first_name' => 'Cy', 'last_name' => 'C', 'phone_primary' => '+254711000003']),
        ];
    });
});

/** A message of a send to a person. */
function sentTo(Person $person, string $batch, string $status, string $body = 'Merry Christmas', array $extra = []): Message
{
    return Message::factory()->create([
        'batch_id' => $batch, 'source_id' => $batch, 'recipient_type' => 'person', 'recipient_id' => $person->id,
        'to_address' => $person->phone_primary, 'to_address_hash' => (string) BlindIndex::of($person->phone_primary),
        'body_rendered' => $body, 'status' => $status, 'created_at' => now()->subHour(), ...$extra,
    ]);
}

it('lists the people of a send who never got it, leaving out those who got the same text elsewhere', function (): void {
    ($this->run)(function (): void {
        sentTo($this->ann, 'B1', 'delivered');
        sentTo($this->ben, 'B1', 'failed', extra: ['last_error_message' => 'Max Number of Messages']);
        sentTo($this->cy, 'B1', 'failed');
        sentTo($this->cy, 'B2', 'sent', extra: ['created_at' => now()]);
    });

    $this->actingAs($this->owner)->get('/t/eye/sms/not-received?batch=B1')->assertOk()->assertInertia(fn (Assert $p): Assert => $p
        ->component('messaging/not-received')
        ->where('batch', 'B1')
        ->has('missing', 1)
        ->where('missing.0.name', 'Ben B')
        ->where('missing.0.error', 'Max Number of Messages')
        ->where('sends.1.batch', 'B1')
        ->where('sends.1.total', 3)
        ->where('sends.1.reached', 1));
});

it('sends an edited message to the people who never got it and then counts them as reached', function (): void {
    ($this->run)(function (): void {
        sentTo($this->ann, 'B1', 'delivered');
        sentTo($this->ben, 'B1', 'failed');
    });

    $this->actingAs($this->owner)->post('/t/eye/sms/not-received/resend', ['batch' => 'B1', 'body' => 'Merry Christmas {{person.first_name}}!'])->assertRedirect();

    $resent = Message::acrossTenants()->where('source_type', 'resend')->sole();
    expect($resent->recipient_id)->toBe($this->ben->id)
        ->and($resent->body_rendered)->toBe('Merry Christmas Ben!')
        ->and($resent->source_id)->toBe('B1')
        ->and($resent->status)->toBe('delivered');

    $this->get('/t/eye/sms/not-received?batch=B1')->assertInertia(fn (Assert $p): Assert => $p->has('missing', 0));
});

it('downloads the list of people who never got it', function (): void {
    ($this->run)(fn (): Message => sentTo($this->ben, 'B1', 'failed'));

    $csv = $this->actingAs($this->owner)->get('/t/eye/sms/not-received/export?batch=B1')->assertOk()->streamedContent();

    expect($csv)->toContain('Ben B')->toContain('+254711000002');
});

it('keeps the check and resend to people allowed to see and send', function (): void {
    ($this->run)(fn (): Message => sentTo($this->ben, 'B1', 'failed'));
    $member = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($member)->get('/t/eye/sms/not-received')->assertForbidden();
    $this->post('/t/eye/sms/not-received/resend', ['batch' => 'B1', 'body' => 'Hi'])->assertForbidden();
    expect(Message::acrossTenants()->count())->toBe(1);
});

it('validates the resend', function (): void {
    $this->actingAs($this->owner)->post('/t/eye/sms/not-received/resend', ['batch' => 'B1', 'body' => ''])->assertSessionHasErrors('body');
});

it('deletes all failed messages of this workspace with their history, and nothing else', function (): void {
    [$failed, $delivered] = ($this->run)(fn (): array => [sentTo($this->ben, 'B1', 'failed'), sentTo($this->ann, 'B1', 'delivered')]);
    ($this->run)(fn () => MessageEvent::query()->create(['message_id' => $failed->id, 'type' => 'failed', 'at' => now()]));
    $other = Tenant::factory()->create(['slug' => 'other']);
    $foreign = resolve(CurrentTenant::class)->runAs($other, fn () => Message::factory()->create(['status' => 'failed']));

    $this->actingAs($this->owner)->delete('/t/eye/sms/outbox/failed')->assertRedirect();

    expect(Message::acrossTenants()->find($failed->id))->toBeNull()
        ->and(MessageEvent::acrossTenants()->where('message_id', $failed->id)->exists())->toBeFalse()
        ->and($delivered->fresh())->not->toBeNull()
        ->and($foreign->fresh())->not->toBeNull();
});

it('deletes only the failed messages of the filtered send', function (): void {
    ($this->run)(function (): void {
        sentTo($this->ben, 'B1', 'failed');
        sentTo($this->cy, 'B2', 'failed');
    });

    $this->actingAs($this->owner)->delete('/t/eye/sms/outbox/failed', ['batch' => 'B1'])->assertRedirect();

    expect(Message::acrossTenants()->pluck('batch_id')->all())->toBe(['B2']);
});

it('does not let users without the delete permission delete messages', function (): void {
    ($this->run)(fn (): Message => sentTo($this->ben, 'B1', 'failed'));
    $member = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($member)->delete('/t/eye/sms/outbox/failed')->assertForbidden();
    expect(Message::acrossTenants()->count())->toBe(1);
});
