<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Data;

/**
 * Driver outcome per message id: accepted with a provider id, or failed with a code/message and
 * whether a retry could help (transport errors, 5xx) or not (bad number, auth).
 */
final readonly class SendResult
{
    /**
     * @param  array<string, string|null>  $accepted  message id => provider message id
     * @param  array<string, array{code: string, message: string, retryable: bool}>  $failed
     */
    public function __construct(public array $accepted = [], public array $failed = []) {}
}
