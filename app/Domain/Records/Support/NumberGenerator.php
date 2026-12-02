<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Domain\Records\Models\NumberSequence;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;

/**
 * Human-readable record numbers from a settings format such as `{PREFIX}-{YYYY}-{SEQ:5}` (spec 04 §1),
 * with a per-tenant sequence row locked during increment.
 */
final readonly class NumberGenerator
{
    public function __construct(private Clock $clock) {}

    public function next(string $entityKey, string $format, string $prefix): string
    {
        $now = $this->clock->now();
        $period = str_contains($format, '{YYYY}') ? $now->format('Y') : '';

        $value = DB::transaction(static function () use ($entityKey, $period): int {
            $row = NumberSequence::query()->where('entity_key', $entityKey)->where('period', $period)->lockForUpdate()->first()
                ?? NumberSequence::query()->create(['entity_key' => $entityKey, 'period' => $period, 'next_value' => 1]);
            $value = $row->next_value;
            $row->update(['next_value' => $value + 1]);

            return $value;
        });

        return (string) preg_replace_callback('/\{SEQ(?::(\d+))?\}/', static fn (array $m): string => str_pad((string) $value, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), strtr($format, [
            '{PREFIX}' => $prefix,
            '{YYYY}' => $now->format('Y'),
            '{YY}' => $now->format('y'),
            '{MM}' => $now->format('m'),
        ]));
    }
}
