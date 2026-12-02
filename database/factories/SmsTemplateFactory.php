<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\SmsTemplate;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsTemplate>
 */
class SmsTemplateFactory extends Factory
{
    use ResolvesTenant;

    protected $model = SmsTemplate::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'key' => fake()->unique()->lexify('tpl_????'),
            'language' => 'en',
            'name' => 'Reminder',
            'category' => 'reminder',
            'body' => 'Hello {{person.first_name}}, see you on {{appointment.date}} at {{appointment.time}}.',
            'is_active' => true,
            'version' => 1,
        ];
    }
}
