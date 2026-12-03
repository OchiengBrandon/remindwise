<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

/** A failed call to an external service; the message is safe to show staff (no secrets). */
final class IntegrationException extends RuntimeException
{
    public function __construct(string $message, public readonly ?Response $response = null)
    {
        parent::__construct($message);
    }
}
