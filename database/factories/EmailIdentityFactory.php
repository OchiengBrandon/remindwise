<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Email\Models\EmailDomain;
use App\Domain\Email\Models\EmailIdentity;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailIdentity>
 */
class EmailIdentityFactory extends Factory
{
    use ResolvesTenant;

    protected $model = EmailIdentity::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $tenant = $this->currentTenantOrNew(),
            'domain_id' => EmailDomain::factory()->state(['tenant_id' => $tenant, 'domain' => 'clinic.example']),
            'from_name' => 'Eye Clinic',
            'from_email' => fake()->unique()->userName().'@clinic.example',
            'is_default' => true,
        ];
    }
}
