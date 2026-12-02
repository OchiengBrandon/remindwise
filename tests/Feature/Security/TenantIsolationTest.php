<?php

declare(strict_types=1);

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantDomain;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\Contracts\PlatformOwned;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TenantModelCatalog;

/*
| Acceptance (spec 01 §8): cross-tenant access to any tenant model returns nothing / 404.
| Every model using BelongsToTenant is picked up automatically — new modules are covered
| the moment their model exists, and the structural tests below force them to opt in.
*/

/**
 * @param  class-string<Model>  $class
 */
function makeForTenant(string $class, Tenant $tenant): Model
{
    /** @var Factory<Model> $factory */
    $factory = $class::factory();

    return resolve(CurrentTenant::class)->runAs($tenant, fn (): Model => $factory->create(['tenant_id' => $tenant->getKey()]));
}

it('isolates every tenant-owned model', function (string $class): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();

    $recordA = makeForTenant($class, $a);
    $recordB = makeForTenant($class, $b);

    $current = resolve(CurrentTenant::class);

    $current->runAs($a, function () use ($class, $recordA, $recordB): void {
        expect($class::query()->whereKey($recordB->getKey())->exists())->toBeFalse()
            ->and($class::query()->find($recordB->getKey()))->toBeNull()
            ->and($class::query()->find($recordA->getKey()))->not->toBeNull()
            ->and($class::query()->pluck($recordA->getKeyName())->all())->not->toContain($recordB->getKey());
    });

    $current->runAs($b, function () use ($class, $recordA): void {
        expect($class::query()->find($recordA->getKey()))->toBeNull();
    });
})->with(TenantModelCatalog::dataset());

it('requires every model whose table has tenant_id to use BelongsToTenant', function (): void {
    $missing = [];

    foreach (TenantModelCatalog::allModels() as $class) {
        $model = new $class;

        if ($model instanceof PlatformOwned) {
            continue;
        }

        if (Schema::hasColumn($model->getTable(), 'tenant_id') && ! in_array(BelongsToTenant::class, class_uses_recursive($class), true)) {
            $missing[] = $class;
        }
    }

    expect($missing)->toBe([]);
});

it('gives every tenant-owned model a factory so isolation can be proven', function (): void {
    $missing = array_filter(
        TenantModelCatalog::tenantOwnedModels(),
        static fn (string $class): bool => ! method_exists($class, 'factory'),
    );

    expect($missing)->toBe([]);
});

it('discovers the tenancy models', function (): void {
    expect(TenantModelCatalog::tenantOwnedModels())->toContain(
        Branch::class,
        TenantDomain::class,
    );
});
