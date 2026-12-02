<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Membership;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Permission;

it('seeds the core catalogue idempotently', function (): void {
    $this->seed(CoreSeeder::class);
    $count = Permission::query()->count();
    $this->seed(CoreSeeder::class);

    expect($count)->toBeGreaterThan(0)->and(Permission::query()->count())->toBe($count);
});

it('seeds local sign-ins once, however often it runs', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    $user = User::query()->where('email', 'demo@example.com')->sole();
    expect(PlatformUser::query()->where('email', 'ops@example.com')->count())->toBe(1)
        ->and(Tenant::query()->pluck('business_type_key', 'slug')->all())->toEqualCanonicalizing(['eldoret-eye' => 'eye_clinic', 'westlands-salon' => 'generic'])
        ->and(Branch::acrossTenants()->count())->toBe(3)
        ->and(Membership::acrossTenants()->where('user_id', $user->id)->where('is_owner', true)->count())->toBe(2);
});

it('does not seed development users in production', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    // Invoked directly: `db:seed` would stop at its production confirmation prompt.
    resolve(DatabaseSeeder::class)->setContainer(app())->__invoke();

    expect(User::query()->count())->toBe(0)->and(Permission::query()->count())->toBeGreaterThan(0);
});
