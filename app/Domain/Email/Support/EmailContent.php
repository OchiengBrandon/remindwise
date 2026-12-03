<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use App\Domain\Email\Models\EmailIdentity;
use App\Domain\Email\Models\EmailMessageDetail;
use App\Domain\Messaging\Models\Message;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Stores the email-specific part of an outbox message: sender, subject, plain text in the database and
 * the HTML body as a file (spec 07 §4: large bodies stay out of the database).
 */
class EmailContent
{
    public function store(Message $message, ?EmailIdentity $identity, string $subject, string $text, ?string $html): EmailMessageDetail
    {
        $html ??= EmailBody::htmlFromText($text, $identity?->signature_html);
        $path = sprintf('email/%s/%s/%s.html', $message->tenant_id, $message->created_at?->format('Ym') ?? date('Ym'), $message->id);
        $this->disk()->put($path, $html);

        return EmailMessageDetail::query()->create([
            'message_id' => $message->id,
            'identity_id' => $identity?->id,
            'from_email' => $identity->from_email ?? '',
            'from_name' => $identity?->from_name,
            'to' => $message->to_address,
            'reply_to' => $identity?->reply_to,
            'subject' => mb_substr($subject, 0, 255),
            'html_path' => $path,
            'text_body' => $text,
        ]);
    }

    public function html(EmailMessageDetail $detail): string
    {
        return $detail->html_path !== null ? (string) $this->disk()->get($detail->html_path) : EmailBody::htmlFromText((string) $detail->text_body);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
