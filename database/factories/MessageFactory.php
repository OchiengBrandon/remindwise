<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Messaging\Models\Message;
use App\Support\Crypto\BlindIndex;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'channel' => 'sms',
            'idempotency_key' => (string) Str::ulid(),
            'to_address' => $to = '+2547'.fake()->numerify('########'),
            'to_address_hash' => (string) BlindIndex::of($to),
            'category' => 'transactional',
            'source_type' => 'manual',
            'body_rendered' => 'Hello',
            'encoding' => 'GSM',
            'segments' => 1,
            'status' => 'queued',
            'scheduled_for' => now(),
        ];
    }
}
