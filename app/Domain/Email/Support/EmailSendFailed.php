<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use RuntimeException;

/** A provider refused or could not take an email. `retryable` = try again later (timeouts, 429, 5xx). */
final class EmailSendFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly bool $retryable)
    {
        parent::__construct($message);
    }
}
