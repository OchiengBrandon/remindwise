<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\ReminderRule;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReminderRule>
 */
class ReminderRuleFactory extends Factory
{
    use ResolvesTenant;

    protected $model = ReminderRule::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'name' => 'Two days before',
            'trigger' => 'appointment.before',
            'offset_minutes' => -2880,
            'template_key' => 'appt_reminder_2d',
            'category' => 'reminder',
            'is_active' => true,
        ];
    }
}
