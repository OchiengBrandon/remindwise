<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Contracts;

use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Data\OutboundSms;
use App\Domain\Messaging\Data\SendResult;
use App\Domain\Messaging\Models\ChannelProvider;

/**
 * SMS provider driver (spec 06 §1). Which drivers exist is code; which is used and how it is
 * configured (credentials, URLs, status maps) is the `channel_providers` row.
 */
interface SmsDriver
{
    public function key(): string;

    /** @return list<array{key: string, label: string, secret: bool}> credential fields for the provider form */
    public function credentialFields(): array;

    /** @return array<string, mixed> default editable config */
    public function defaultConfig(): array;

    /** @param list<OutboundSms> $batch */
    public function send(ChannelProvider $provider, string $senderId, array $batch): SendResult;

    public function test(ChannelProvider $provider): ConnectionTest;

    /**
     * Normalised delivery reports from a webhook request: provider message id → status, raw status, error.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{provider_message_id: string, status: string, raw: string, error: string|null, at: string|null}>
     */
    public function parseDeliveryReports(ChannelProvider $provider, array $input): array;
}
