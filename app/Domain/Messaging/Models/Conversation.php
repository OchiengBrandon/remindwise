<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inbox thread for one channel address (spec 08 §1). Its messages are every message to or from
 * `address_hash` on `channel`, in both directions.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $channel
 * @property string $address
 * @property string $address_hash
 * @property string|null $party_type
 * @property string|null $party_id
 * @property string $status
 * @property string|null $assigned_user_id
 * @property CarbonImmutable|null $last_message_at
 * @property CarbonImmutable|null $last_inbound_at
 * @property int $unread_count
 * @property CarbonImmutable|null $snoozed_until
 * @property list<string>|null $labels
 */
#[UseFactory(ConversationFactory::class)]
class Conversation extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    public const string OPEN = 'open';

    public const string RESOLVED = 'resolved';

    public const string SNOOZED = 'snoozed';

    protected $fillable = ['channel', 'address', 'address_hash', 'party_type', 'party_id', 'status', 'assigned_user_id', 'last_message_at', 'last_inbound_at', 'unread_count', 'snoozed_until', 'labels'];

    protected function casts(): array
    {
        return [
            'address' => 'encrypted',
            'last_message_at' => 'immutable_datetime',
            'last_inbound_at' => 'immutable_datetime',
            'snoozed_until' => 'immutable_datetime',
            'unread_count' => 'integer',
            'labels' => 'array',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'party_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /** @return Builder<Message> */
    public function messages(): Builder
    {
        return Message::query()->where('channel', $this->channel)->where('to_address_hash', $this->address_hash);
    }

    /** @param list<string> $add */
    public function addLabels(array $add): void
    {
        $this->labels = array_values(array_unique([...($this->labels ?? []), ...$add]));
    }
}
