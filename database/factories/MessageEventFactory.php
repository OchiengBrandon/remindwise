<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageEvent>
 */
class MessageEventFactory extends Factory
{
    use ResolvesTenant;

    protected $model = MessageEvent::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'message_id' => Message::factory(),
            'type' => 'queued',
            'at' => now(),
        ];
    }
}
