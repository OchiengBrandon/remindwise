<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Data;

/** One personalised SMS in a batch: E.164 number, text, and the message id it belongs to. */
final readonly class OutboundSms
{
    public function __construct(public string $messageId, public string $to, public string $text, public bool $unicode) {}
}
