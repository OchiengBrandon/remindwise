<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Email\Models\EmailDomain;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailDomain>
 */
class EmailDomainFactory extends Factory
{
    use ResolvesTenant;

    protected $model = EmailDomain::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'domain' => fake()->unique()->domainName(),
        ];
    }
}
