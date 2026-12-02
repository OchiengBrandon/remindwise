<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\NumberSequence;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NumberSequence>
 */
class NumberSequenceFactory extends Factory
{
    use ResolvesTenant;

    protected $model = NumberSequence::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'entity_key' => 'person',
            'period' => '',
            'next_value' => 1,
        ];
    }
}
