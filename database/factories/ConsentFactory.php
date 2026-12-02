<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Consent;
use App\Domain\Records\Models\Person;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Consent>
 */
class ConsentFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Consent::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'person_id' => Person::factory(),
            'channel' => 'sms',
            'category' => 'reminder',
            'status' => 'granted',
            'source' => 'verbal_staff',
            'recorded_at' => now(),
        ];
    }
}
