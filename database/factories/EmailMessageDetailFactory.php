<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Email\Models\EmailMessageDetail;
use App\Domain\Messaging\Models\Message;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailMessageDetail>
 */
class EmailMessageDetailFactory extends Factory
{
    use ResolvesTenant;

    protected $model = EmailMessageDetail::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $tenant = $this->currentTenantOrNew(),
            'message_id' => Message::factory()->state(['tenant_id' => $tenant, 'channel' => 'email']),
            'from_email' => 'bookings@clinic.example',
            'from_name' => 'Eye Clinic',
            'to' => fake()->safeEmail(),
            'subject' => 'Your appointment',
            'text_body' => 'Hello',
        ];
    }
}
