<?php

declare(strict_types=1);

namespace App\Domain\Email\Drivers;

use App\Domain\Email\Contracts\EmailDriver;
use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;
use Illuminate\Support\Facades\Log;

/** Development driver: writes the email to the log instead of sending it (spec 07 §1 `log`). */
final readonly class LogDriver implements EmailDriver
{
    public function key(): string
    {
        return 'log';
    }

    public function credentialFields(): array
    {
        return [];
    }

    public function configFields(): array
    {
        return [['key' => 'mark_delivered', 'label' => 'Mark as delivered', 'type' => 'bool']];
    }

    public function defaultConfig(): array
    {
        return ['mark_delivered' => true];
    }

    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult
    {
        Log::info('email (log driver)', ['to' => $email->to, 'from' => $email->fromEmail, 'subject' => $email->subject, 'reference' => $email->reference]);

        return new EmailSendResult('log-'.$email->reference);
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        return new ConnectionTest(true, __('Log driver: emails are written to the application log.'));
    }
}
