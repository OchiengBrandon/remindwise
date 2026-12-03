<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Builds a mailer transport from a provider row at send time (spec 07 §1: never a queued Mailable on
 * an on-demand mailer). Bound in the container so tests can swap in a recording transport.
 */
class EmailTransportFactory
{
    /** @param array<string, mixed> $config Laravel mailer config (transport, host, port, …) */
    public function make(array $config): TransportInterface
    {
        return Mail::build($config)->getSymfonyTransport();
    }
}
