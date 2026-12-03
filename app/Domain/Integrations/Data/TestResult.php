<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Data;

final readonly class TestResult
{
    public function __construct(public bool $ok, public string $message) {}
}
