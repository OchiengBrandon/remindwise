<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Support;

use App\Support\Facades\Settings;

/**
 * Appointment statuses are settings data (spec 05 §2): each has a key, label, colour and a `stage`
 * the engine understands (open, completed, no_show, cancelled).
 */
final class StatusPipeline
{
    /** @return list<array{key: string, label: string, color: string, stage: string}> */
    public static function all(): array
    {
        /** @var list<array{key: string, label: string, color: string, stage: string}> */
        return array_values(Settings::get('scheduling.statuses')->array());
    }

    /** @return list<string> */
    public static function keys(?string $stage = null): array
    {
        return array_values(array_column(array_filter(self::all(), static fn (array $s): bool => $stage === null || $s['stage'] === $stage), 'key'));
    }

    public static function initial(): string
    {
        return self::keys('open')[0] ?? self::all()[0]['key'];
    }

    public static function stageOf(string $status): ?string
    {
        foreach (self::all() as $s) {
            if ($s['key'] === $status) {
                return $s['stage'];
            }
        }

        return null;
    }

    /** Behaviour flags on a status row: `confirms` (marks confirmed), `checks_in` (records arrival). */
    public static function flag(string $status, string $flag): bool
    {
        foreach (Settings::get('scheduling.statuses')->array() as $s) {
            if (is_array($s) && ($s['key'] ?? null) === $status) {
                return (bool) ($s[$flag] ?? false);
            }
        }

        return false;
    }

    /** First status with the given stage, e.g. the one used to mark no-shows. */
    public static function firstOf(string $stage): ?string
    {
        return self::keys($stage)[0] ?? null;
    }
}
