<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Models\TenantDomain;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantDomain>
 */
class TenantDomainFactory extends Factory
{
    use ResolvesTenant;

    protected $model = TenantDomain::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'domain' => 'book.'.fake()->unique()->domainWord().'.co.ke',
            'is_primary' => false,
        ];
    }

    public function verified(): static
    {
        return $this->afterCreating(function (TenantDomain $domain): void {
            $domain->forceFill(['verified_at' => now(), 'last_checked_at' => now()])->save();
        });
    }

    public function primary(): static
    {
        return $this->state(fn (): array => ['is_primary' => true]);
    }
}
