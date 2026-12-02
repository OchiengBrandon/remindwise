<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
