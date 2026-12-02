<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $town = fake()->randomElement(['Nairobi', 'Eldoret', 'Kisumu', 'Nakuru', 'Mombasa', 'Thika', 'Nyeri', 'Machakos']);
        $name = $town.' '.fake()->randomElement(['Eye Centre', 'Family Clinic', 'Beauty Lounge', 'Fitness Hub', 'Auto Care', 'Dental Studio']);

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'business_type_key' => 'generic',
            'status' => TenantStatus::Active,
            'timezone' => 'Africa/Nairobi',
            'onboarding_state' => null,
            'trial_ends_at' => null,
        ];
    }

    public function onboarding(): static
    {
        return $this->state(fn (): array => [
            'status' => TenantStatus::Onboarding,
            'onboarding_state' => ['step' => 'business_details', 'completed' => []],
            'trial_ends_at' => now()->addDays(14),
        ]);
    }

    public function suspended(string $reason = 'Unpaid invoice'): static
    {
        return $this->state(fn (): array => ['status' => TenantStatus::Suspended])
            ->afterCreating(function (Tenant $tenant) use ($reason): void {
                $tenant->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason])->save();
            });
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => TenantStatus::Closed])
            ->afterCreating(function (Tenant $tenant): void {
                $tenant->forceFill(['closed_at' => now()])->save();
            });
    }

    public function ofType(string $businessTypeKey): static
    {
        return $this->state(fn (): array => ['business_type_key' => $businessTypeKey]);
    }

    public function withDefaultBranch(): static
    {
        return $this->afterCreating(function (Tenant $tenant): void {
            BranchFactory::new()->for($tenant)->default()->create();
        });
    }
}
