<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Identity\Models\Membership;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local sign-ins for development and browser checks (never runs in production): a platform owner,
 * a workspace user who owns two workspaces on different business types, and their branches.
 * Rich per-pack demo data arrives with `remindwise:seed --mode=full` (M16-T06).
 */
final class DevelopmentSeeder extends Seeder
{
    public const string PASSWORD = 'password';

    public function run(CurrentTenant $current): void
    {
        PlatformUser::query()->firstOrCreate(['email' => 'ops@example.com'], [
            'name' => 'Ops Owner',
            'password' => self::PASSWORD,
            'role' => PlatformRole::Owner,
        ]);

        $user = User::query()->firstOrCreate(['email' => 'demo@example.com'], [
            'name' => 'Demo Admin',
            'password' => self::PASSWORD,
        ]);

        $workspaces = [
            ['slug' => 'eldoret-eye', 'name' => 'Eldoret Eye Centre', 'type' => 'eye_clinic', 'branches' => ['Eldoret Town', 'Kapsabet']],
            ['slug' => 'westlands-salon', 'name' => 'Westlands Salon', 'type' => 'generic', 'branches' => ['Westlands']],
        ];

        foreach ($workspaces as $spec) {
            $tenant = Tenant::query()->where('slug', $spec['slug'])->first()
                ?? Tenant::factory()->ofType($spec['type'])->create(['slug' => $spec['slug'], 'name' => $spec['name']]);

            $current->runAs($tenant, static function () use ($user, $spec): void {
                foreach ($spec['branches'] as $index => $name) {
                    if (! Branch::query()->where('name', $name)->exists()) {
                        Branch::factory()->create(['name' => $name, 'is_default' => $index === 0]);
                    }
                }

                if (! Membership::query()->where('user_id', $user->id)->exists()) {
                    Membership::factory()->owner()->for($user)->create();
                }
            });
        }
    }
}
