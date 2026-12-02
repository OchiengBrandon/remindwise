<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Data;

final readonly class ConnectionTest
{
    public function __construct(public bool $ok, public string $message, public ?string $balance = null, public int $latencyMs = 0) {}
}
