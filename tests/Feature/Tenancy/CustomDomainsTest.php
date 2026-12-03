<?php

declare(strict_types=1);

use App\Domain\Audit\Models\Activity;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Contracts\DnsResolver;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Domain\Tenancy\Support\TenantHostResolver;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

final class FakeDns implements DnsResolver
{
    /** @var array<string, list<string>> */
    public array $records = [];

    public function txt(string $host): array
    {
        return $this->records[$host] ?? [];
    }

    public function mx(string $host): array
    {
        return [];
    }

    public function cname(string $host): array
    {
        return [];
    }
}

beforeEach(function (): void {
    $this->artisan('remindwise:permissions-sync');
    config(['app.url' => 'https://app.platform.test', 'remindwise.tenancy.root_domain' => 'platform.test']);
    $this->dns = new FakeDns;
    app()->instance(DnsResolver::class, $this->dns);

    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->admin = User::factory()->memberOf($this->tenant)->create();
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        $role = Role::factory()->create();
        $role->givePermissionTo('settings.manage');
        $this->admin->assignRole($role);
    });
});

function publishTxt(FakeDns $dns, TenantDomain $domain): void
{
    $dns->records['_domain-verify.'.$domain->domain] = ['unrelated=1', 'domain-verification='.$domain->verification_token];
}

it('adds a normalised domain and shows the DNS records to create', function (): void {
    $this->actingAs($this->admin)->post('/t/acme/domains', ['domain' => 'https://Book.Acme-Clinic.co.ke/path'])->assertRedirect('/t/acme/domains');

    $domain = TenantDomain::acrossTenants()->sole();
    expect($domain->domain)->toBe('book.acme-clinic.co.ke')->and($domain->tenant_id)->toBe($this->tenant->id)->and($domain->isVerified())->toBeFalse();

    $this->get('/t/acme/domains')->assertInertia(fn (Assert $page): Assert => $page
        ->component('domains/index')
        ->where('domains.0.txt_name', '_domain-verify.book.acme-clinic.co.ke')
        ->where('domains.0.txt_value', 'domain-verification='.$domain->verification_token)
        ->where('cname_target', 'app.platform.test'));
});

it('rejects invalid, platform and duplicate domains', function (string $input): void {
    TenantDomain::factory()->for(Tenant::factory())->create(['domain' => 'taken.example.com']);

    $this->actingAs($this->admin)->post('/t/acme/domains', ['domain' => $input])->assertSessionHasErrors('domain');
    expect(TenantDomain::acrossTenants()->count())->toBe(1);
})->with(['not a domain', 'localhost', 'acme.platform.test', 'app.platform.test', 'taken.example.com', '-bad.example.com']);

it('verifies through the TXT record, audits it and then routes the host', function (): void {
    $domain = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => TenantDomain::factory()->create(['domain' => 'book.acme.co.ke']));

    $this->actingAs($this->admin)->post("/t/acme/domains/{$domain->id}/verify")->assertSessionHasErrors('domain');
    expect($domain->fresh()->isVerified())->toBeFalse()->and($domain->fresh()->last_checked_at)->not->toBeNull()
        ->and(resolve(TenantHostResolver::class)->slugForHost('book.acme.co.ke'))->toBeNull();

    publishTxt($this->dns, $domain);
    $this->post("/t/acme/domains/{$domain->id}/verify")->assertRedirect('/t/acme/domains')->assertSessionHasNoErrors();

    expect($domain->fresh()->isVerified())->toBeTrue()
        ->and(Activity::acrossTenants()->where('event', 'domain_verified')->value('tenant_id'))->toBe($this->tenant->id)
        ->and(resolve(TenantHostResolver::class)->slugForHost('book.acme.co.ke'))->toBe('acme');
});

it('keeps exactly one primary domain and only verified ones can be primary', function (): void {
    [$a, $b] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        TenantDomain::factory()->create(['domain' => 'a.acme.co.ke', 'verified_at' => now(), 'is_primary' => true]),
        TenantDomain::factory()->create(['domain' => 'b.acme.co.ke']),
    ]);

    $this->actingAs($this->admin)->put("/t/acme/domains/{$b->id}/primary")->assertSessionHasErrors('domain');

    $b->forceFill(['verified_at' => now()])->save();
    $this->put("/t/acme/domains/{$b->id}/primary")->assertRedirect();
    expect($a->fresh()->is_primary)->toBeFalse()->and($b->fresh()->is_primary)->toBeTrue();

    $this->delete("/t/acme/domains/{$a->id}")->assertRedirect();
    expect(TenantDomain::acrossTenants()->count())->toBe(1);
});

it('denies members without settings.manage and hides other tenants\' domains', function (): void {
    $member = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($member)->get('/t/acme/domains')->assertForbidden();
    $this->actingAs($member)->post('/t/acme/domains', ['domain' => 'x.example.com'])->assertForbidden();

    $foreign = TenantDomain::factory()->for(Tenant::factory())->create(['domain' => 'other.example.com']);
    $this->actingAs($this->admin)->post("/t/acme/domains/{$foreign->id}/verify")->assertNotFound();
    $this->actingAs($this->admin)->delete("/t/acme/domains/{$foreign->id}")->assertNotFound();
});

it('verifies pending domains from the scheduler command', function (): void {
    $other = Tenant::factory()->create();
    $ready = TenantDomain::factory()->for($other)->create(['domain' => 'ready.example.com']);
    TenantDomain::factory()->for($other)->create(['domain' => 'waiting.example.com']);
    publishTxt($this->dns, $ready);

    $this->artisan('remindwise:domains-verify')->expectsOutputToContain('1 domain(s) verified')->assertSuccessful();
    expect($ready->fresh()->isVerified())->toBeTrue()
        ->and(TenantDomain::acrossTenants()->where('domain', 'waiting.example.com')->value('verified_at'))->toBeNull();
});
