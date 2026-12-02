<?php

declare(strict_types=1);

use App\Domain\Tenancy\Exceptions\NoTenantContext;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware(['web', 'tenant'])->prefix('t/{tenant}')->group(function (): void {
        Route::get('probe', fn () => response()->json([
            'tenant' => resolve(CurrentTenant::class)->get()?->slug,
            'params' => request()->route()?->parameters(),
            'self' => route('probe.self'),
        ]))->name('probe.self');
        Route::get('branches/{branch}', fn (Branch $branch) => response()->json(['id' => $branch->id]));
    });
    Route::getRoutes()->refreshNameLookups();
});

it('resolves tenants from the /t/{slug} path and hides the parameter', function (): void {
    Tenant::factory()->create(['slug' => 'eldoret-eye']);

    $this->getJson('/t/eldoret-eye/probe')
        ->assertOk()
        ->assertJson(['tenant' => 'eldoret-eye', 'params' => []])
        ->assertJsonPath('self', url('/t/eldoret-eye/probe'));
});

it('returns 404 for unknown tenants and 403 for suspended ones', function (): void {
    Tenant::factory()->suspended()->create(['slug' => 'paused']);

    $this->getJson('/t/nope/probe')->assertNotFound();
    $this->getJson('/t/paused/probe')->assertForbidden();
});

it('resolves subdomains in subdomain mode and strips the prefix from generated URLs', function (): void {
    config(['remindwise.tenancy.resolution_mode' => 'subdomain', 'remindwise.tenancy.root_domain' => 'remindwise.test']);
    Tenant::factory()->create(['slug' => 'kisumu']);

    $this->getJson('http://kisumu.remindwise.test/probe')
        ->assertOk()
        ->assertJson(['tenant' => 'kisumu'])
        ->assertJsonPath('self', 'http://kisumu.remindwise.test/probe');

    $this->getJson('http://www.remindwise.test/probe')->assertNotFound();
});

it('ignores subdomains in path mode', function (): void {
    config(['remindwise.tenancy.root_domain' => 'remindwise.test']);
    Tenant::factory()->create(['slug' => 'kisumu']);

    $this->getJson('http://kisumu.remindwise.test/probe')->assertNotFound();
});

it('resolves verified custom domains only', function (): void {
    $tenant = Tenant::factory()->create(['slug' => 'nyali']);
    TenantDomain::factory()->for($tenant)->verified()->create(['domain' => 'book.nyali.co.ke']);
    TenantDomain::factory()->for($tenant)->create(['domain' => 'pending.nyali.co.ke']);

    $this->getJson('http://book.nyali.co.ke/probe')->assertOk()->assertJson(['tenant' => 'nyali']);
    $this->getJson('http://pending.nyali.co.ke/probe')->assertNotFound();
});

it('scopes tenant-owned models and returns 404 for other tenants\' records', function (): void {
    $a = Tenant::factory()->create(['slug' => 'a']);
    $b = Tenant::factory()->create(['slug' => 'b']);
    $branchA = Branch::factory()->for($a)->create();
    $branchB = Branch::factory()->for($b)->create();

    $this->getJson("/t/a/branches/{$branchA->id}")->assertOk();
    $this->getJson("/t/a/branches/{$branchB->id}")->assertNotFound();

    $current = resolve(CurrentTenant::class);
    $current->set($a);
    expect(Branch::query()->pluck('id')->all())->toBe([$branchA->id])
        ->and(Branch::acrossTenants()->count())->toBe(2);
});

it('fills tenant_id automatically and refuses cross-tenant writes', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $current = resolve(CurrentTenant::class);

    $branch = $current->runAs($a, fn () => Branch::factory()->create(['tenant_id' => null]));
    expect($branch->tenant_id)->toBe($a->id)
        ->and($current->get())->toBeNull();

    $current->set($a);
    expect(fn () => Branch::factory()->for($b)->create())->toThrow(TenantMismatch::class)
        ->and(fn () => $branch->update(['tenant_id' => $b->id]))->toThrow(TenantMismatch::class);
});

it('requires a tenant when asked', function (): void {
    expect(fn () => resolve(CurrentTenant::class)->require())->toThrow(NoTenantContext::class);
});
