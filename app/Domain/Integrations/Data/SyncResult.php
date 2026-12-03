<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Data;

final readonly class SyncResult
{
    /**
     * @param  array<string, int>  $stats
     * @param  array<string, mixed>|null  $cursor  where the next run continues
     */
    public function __construct(public array $stats = [], public ?array $cursor = null) {}
}
