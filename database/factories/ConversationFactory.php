<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\Conversation;
use App\Support\Crypto\BlindIndex;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Conversation::class;

    public function definition(): array
    {
        $phone = '+2547'.fake()->numerify('########');

        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'channel' => 'sms',
            'address' => $phone,
            'address_hash' => BlindIndex::of($phone),
            'status' => Conversation::OPEN,
            'last_message_at' => now(),
            'last_inbound_at' => now(),
            'unread_count' => 1,
        ];
    }

    public function resolved(): static
    {
        return $this->state(['status' => Conversation::RESOLVED, 'unread_count' => 0]);
    }
}
