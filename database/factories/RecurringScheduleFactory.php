<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\RecurringSchedule;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecurringSchedule>
 */
class RecurringScheduleFactory extends Factory
{
    use ResolvesTenant;

    protected $model = RecurringSchedule::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'name' => 'Monthly newsletter',
            'rrule' => 'FREQ=MONTHLY;BYMONTHDAY=1',
            'send_time' => '09:00',
            'audience' => 'all_people',
            'template_key' => 'birthday',
            'category' => 'marketing',
            'is_active' => true,
        ];
    }
}
