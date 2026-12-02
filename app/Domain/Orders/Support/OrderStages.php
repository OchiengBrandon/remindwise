<?php

declare(strict_types=1);

namespace App\Domain\Orders\Support;

use App\Support\Facades\Settings;

/** Order pipeline from `orders.stages` (key, label, colour, engine stage: open | ready | collected | cancelled). */
final class OrderStages
{
    /** @return list<array{key: string, label: string, color: string, stage: string}> */
    public static function all(): array
    {
        /** @var list<array{key: string, label: string, color: string, stage: string}> */
        return array_values(Settings::get('orders.stages')->array());
    }

    /** @return list<string> */
    public static function keys(?string $stage = null): array
    {
        return array_values(array_column(array_filter(self::all(), static fn (array $s): bool => $stage === null || $s['stage'] === $stage), 'key'));
    }

    public static function stageOf(string $key): ?string
    {
        foreach (self::all() as $s) {
            if ($s['key'] === $key) {
                return $s['stage'];
            }
        }

        return null;
    }
}
