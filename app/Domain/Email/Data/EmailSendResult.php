<?php

declare(strict_types=1);

namespace App\Domain\Email\Data;

final readonly class EmailSendResult
{
    public function __construct(public string $providerMessageId, public ?string $smtpMessageId = null) {}
}
