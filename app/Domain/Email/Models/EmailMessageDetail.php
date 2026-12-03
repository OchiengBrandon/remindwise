<?php

declare(strict_types=1);

namespace App\Domain\Email\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Messaging\Models\Message;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\EmailMessageDetailFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Email-only parts of an outbox message (spec 07 §4). The HTML body lives in storage, not the database.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $message_id
 * @property string|null $identity_id
 * @property string $from_email
 * @property string|null $from_name
 * @property string $to
 * @property list<string>|null $cc
 * @property list<string>|null $bcc
 * @property string|null $reply_to
 * @property string $subject
 * @property string|null $preheader
 * @property string|null $html_path
 * @property string|null $text_body
 * @property string|null $provider_message_id
 * @property string|null $smtp_message_id
 * @property int $open_count
 * @property CarbonImmutable|null $first_opened_at
 * @property int $click_count
 * @property CarbonImmutable|null $first_clicked_at
 * @property string|null $bounce_type
 * @property CarbonImmutable|null $complaint_at
 * @property CarbonImmutable|null $unsubscribed_at
 * @property list<array{name: string, mime: string, path: string}>|null $attachments
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Message $message
 */
#[UseFactory(EmailMessageDetailFactory::class)]
class EmailMessageDetail extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<EmailMessageDetailFactory> */
    use HasFactory;

    protected $fillable = ['message_id', 'identity_id', 'from_email', 'from_name', 'to', 'cc', 'bcc', 'reply_to', 'subject', 'preheader', 'html_path', 'text_body', 'provider_message_id', 'smtp_message_id', 'open_count', 'first_opened_at', 'click_count', 'first_clicked_at', 'bounce_type', 'complaint_at', 'unsubscribed_at', 'attachments'];

    protected function casts(): array
    {
        return [
            'to' => 'encrypted',
            'cc' => 'array',
            'bcc' => 'array',
            'attachments' => 'array',
            'open_count' => 'integer',
            'click_count' => 'integer',
            'first_opened_at' => 'immutable_datetime',
            'first_clicked_at' => 'immutable_datetime',
            'complaint_at' => 'immutable_datetime',
            'unsubscribed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['to', 'text_body', 'open_count', 'first_opened_at', 'click_count', 'first_clicked_at'];
    }
}
