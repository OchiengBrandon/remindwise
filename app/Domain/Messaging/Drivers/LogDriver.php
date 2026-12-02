<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Drivers;

use App\Domain\Messaging\Contracts\SmsDriver;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Data\SendResult;
use App\Domain\Messaging\Models\ChannelProvider;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Development / training driver (spec 06 §7): writes messages to the log and reports them delivered. */
final class LogDriver implements SmsDriver
{
    public function key(): string
    {
        return 'log';
    }

    public function credentialFields(): array
    {
        return [];
    }

    public function defaultConfig(): array
    {
        return ['mark_delivered' => true];
    }

    public function send(ChannelProvider $provider, string $senderId, array $batch): SendResult
    {
        $accepted = [];
        foreach ($batch as $sms) {
            Log::info('sms (log driver)', ['to' => $sms->to, 'sender' => $senderId, 'text' => $sms->text, 'message_id' => $sms->messageId]);
            $accepted[$sms->messageId] = 'log-'.Str::lower((string) Str::ulid());
        }

        return new SendResult($accepted);
    }

    public function test(ChannelProvider $provider): ConnectionTest
    {
        return new ConnectionTest(true, __('The log driver is ready. Messages are written to the application log.'));
    }

    public function parseDeliveryReports(ChannelProvider $provider, array $input): array
    {
        return [];
    }
}
