<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string|null $branch_id
 * @property string $channel
 * @property string $direction
 * @property string $idempotency_key
 * @property string $recipient_type
 * @property string|null $recipient_id
 * @property string $to_address
 * @property string $to_address_hash
 * @property string $category
 * @property string $source_type
 * @property string|null $source_id
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $template_key
 * @property string $body_rendered
 * @property string|null $encoding
 * @property int $segments
 * @property string|null $provider_id
 * @property string|null $sender_id
 * @property string $status
 * @property string|null $skip_reason
 * @property CarbonImmutable $scheduled_for
 * @property CarbonImmutable|null $deferred_from
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $failed_at
 * @property int $attempts
 * @property string|null $last_error_code
 * @property string|null $last_error_message
 * @property string|null $provider_message_id
 * @property string|null $provider_status_raw
 * @property string|null $batch_id
 * @property string|null $created_by
 * @property string $provider_message_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(MessageFactory::class)]
class Message extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $fillable = ['branch_id', 'channel', 'direction', 'idempotency_key', 'recipient_type', 'recipient_id', 'to_address', 'to_address_hash', 'category', 'source_type', 'source_id', 'subject_type', 'subject_id', 'template_key', 'body_rendered', 'encoding', 'segments', 'provider_id', 'sender_id', 'status', 'skip_reason', 'scheduled_for', 'deferred_from', 'submitted_at', 'delivered_at', 'failed_at', 'attempts', 'last_error_code', 'last_error_message', 'provider_message_id', 'provider_status_raw', 'batch_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'to_address' => 'encrypted',
            'scheduled_for' => 'immutable_datetime',
            'deferred_from' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'segments' => 'integer',
            'attempts' => 'integer',
        ];
    }

    /** @return HasMany<MessageEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(MessageEvent::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'recipient_id');
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['to_address', 'to_address_hash', 'body_rendered'];
    }
}
