<?php

declare(strict_types=1);

use App\Domain\Tenancy\Jobs\TenantQueuedJob;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

final class RecordTenantSeenJob extends TenantQueuedJob
{
    public function handle(CurrentTenant $current): void
    {
        Cache::put('seen', [
            'tenant' => $current->id(),
            'branches' => Branch::query()->count(),
            'context' => Context::get('tenant_id'),
            'correlation' => Context::get('correlation_id'),
        ]);
    }
}

beforeEach(function (): void {
    config(['queue.default' => 'database', 'cache.default' => 'array']);
});

function workOnce(): void
{
    Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);
}

it('restores the dispatching tenant inside the worker', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    Branch::factory()->for($a)->count(2)->create();
    Branch::factory()->for($b)->count(5)->create();

    $current = resolve(CurrentTenant::class);
    Context::add('correlation_id', 'corr-test-123');
    $current->runAs($a, fn (): mixed => Bus::dispatch(new RecordTenantSeenJob));

    expect($current->get())->toBeNull();
    Context::forget(['tenant_id', 'correlation_id']);

    workOnce();

    expect(Cache::get('seen'))->toBe([
        'tenant' => $a->id,
        'branches' => 2,
        'context' => $a->id,
        'correlation' => 'corr-test-123',
    ])->and($current->get())->toBeNull();
});

it('runs platform jobs without a tenant', function (): void {
    Branch::factory()->count(3)->create();

    dispatch(new RecordTenantSeenJob);
    workOnce();

    expect(Cache::get('seen')['tenant'])->toBeNull()
        ->and(Cache::get('seen')['branches'])->toBe(3);
});

it('fails the job when its tenant no longer exists', function (): void {
    $tenant = Tenant::factory()->create();
    resolve(CurrentTenant::class)->runAs($tenant, fn (): mixed => Bus::dispatch(new RecordTenantSeenJob));
    Context::forget('tenant_id');
    $tenant->forceDelete();

    workOnce();

    expect(Cache::get('seen'))->toBeNull()
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and((string) DB::table('failed_jobs')->value('exception'))->toContain('no longer exists');
});

it('assigns and echoes correlation ids on requests', function (): void {
    $this->get('/up', ['X-Request-Id' => 'abcDEF123456'])->assertHeader('X-Request-Id', 'abcDEF123456');

    $generated = $this->get('/up', ['X-Request-Id' => 'bad id with spaces'])->headers->get('X-Request-Id');
    expect($generated)->toMatch('/^[0-9A-HJKMNP-TV-Z]{26}$/');
});

it('adds the tenant id to the log context when the tenant changes', function (): void {
    $tenant = Tenant::factory()->create();

    resolve(CurrentTenant::class)->set($tenant);
    expect(Context::get('tenant_id'))->toBe($tenant->id);

    resolve(CurrentTenant::class)->forget();
    expect(Context::has('tenant_id'))->toBeFalse();
});
