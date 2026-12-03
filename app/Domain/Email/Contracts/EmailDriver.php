<?php

declare(strict_types=1);

namespace App\Domain\Email\Contracts;

use App\Domain\Email\Data\EmailSendResult;
use App\Domain\Email\Data\OutboundEmail;
use App\Domain\Email\Support\EmailSendFailed;
use App\Domain\Messaging\Data\ConnectionTest;
use App\Domain\Messaging\Models\ChannelProvider;

/**
 * Email provider driver (spec 07 §1). Which drivers exist is code; which one a workspace uses and how
 * it is set up (credentials, endpoints, DNS hints) is its `channel_providers` row (channel = email).
 */
interface EmailDriver
{
    public function key(): string;

    /** @return list<array{key: string, label: string, secret: bool}> secret fields for the provider form */
    public function credentialFields(): array;

    /**
     * Editable settings shown on the provider form, with their defaults in defaultConfig().
     *
     * @return list<array{key: string, label: string, type: 'text'|'number'|'select'|'bool', options?: list<string>}>
     */
    public function configFields(): array;

    /** @return array<string, mixed> */
    public function defaultConfig(): array;

    /** @throws EmailSendFailed */
    public function send(ChannelProvider $provider, OutboundEmail $email): EmailSendResult;

    public function test(ChannelProvider $provider): ConnectionTest;
}
