<?php

declare(strict_types=1);

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantDomain;
use Illuminate\Database\QueryException;

it('creates tenants with branches and domains', function (): void {
    $tenant = Tenant::factory()->withDefaultBranch()->create();
    TenantDomain::factory()->for($tenant)->verified()->create(['domain' => ' Book.Example.CO.KE. ']);

    $tenant->load(['branches', 'domains', 'defaultBranch']);

    expect($tenant->status)->toBe(TenantStatus::Active)
        ->and($tenant->branches)->toHaveCount(1)
        ->and($tenant->defaultBranch?->is_default)->toBeTrue()
        ->and($tenant->domains->first()?->domain)->toBe('book.example.co.ke')
        ->and($tenant->domains->first()?->isVerified())->toBeTrue();
});

it('keeps a single default branch per tenant', function (): void {
    $tenant = Tenant::factory()->create();
    $first = Branch::factory()->for($tenant)->default()->create();
    $second = Branch::factory()->for($tenant)->default()->create();
    $otherTenantDefault = Branch::factory()->default()->create();

    expect($first->fresh()?->is_default)->toBeFalse()
        ->and($second->fresh()?->is_default)->toBeTrue()
        ->and($otherTenantDefault->fresh()?->is_default)->toBeTrue();

    $first->update(['is_default' => true]);

    expect($second->fresh()?->is_default)->toBeFalse();
});

it('enforces unique branch codes per tenant but not across tenants', function (): void {
    $tenant = Tenant::factory()->create();
    Branch::factory()->for($tenant)->create(['code' => 'WST']);
    Branch::factory()->create(['code' => 'WST']);

    expect(fn () => Branch::factory()->for($tenant)->create(['code' => 'WST']))->toThrow(QueryException::class);
});

it('knows tenant lifecycle transitions and access rules', function (): void {
    expect(TenantStatus::Active->canTransitionTo(TenantStatus::Suspended))->toBeTrue()
        ->and(TenantStatus::Closed->canTransitionTo(TenantStatus::Active))->toBeFalse()
        ->and(TenantStatus::Suspended->allowsAccess())->toBeFalse()
        ->and(TenantStatus::Onboarding->allowsAccess())->toBeTrue()
        ->and(TenantStatus::Onboarding->allowsMessaging())->toBeFalse();

    $suspended = Tenant::factory()->suspended()->create();
    expect($suspended->fresh()?->suspended_at)->not->toBeNull()
        ->and($suspended->isAccessible())->toBeFalse();
});

it('builds DNS TXT verification records and map links', function (): void {
    $domain = TenantDomain::factory()->create(['domain' => 'book.clinic.co.ke']);
    $branch = Branch::factory()->create(['latitude' => -1.2676, 'longitude' => 36.8108, 'map_url' => null]);

    expect($domain->txtRecordName('_rw'))->toBe('_rw.book.clinic.co.ke')
        ->and($domain->txtRecordValue('rw'))->toStartWith('rw-verification=')
        ->and(strlen($domain->verification_token))->toBe(40)
        ->and($branch->mapLink())->toContain('mlat=-1.2676000');
});
