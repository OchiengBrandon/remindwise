<?php

declare(strict_types=1);

namespace App\Domain\Settings\Support;

use App\Domain\Settings\Enums\SettingType;
use App\Domain\Settings\Models\SettingDefinition;
use App\Support\Time\LocalTime;
use App\Support\Time\TimeRange;
use App\Support\Time\WeekdaySet;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use RRule\RRule;

/**
 * Turns stored JSON into the PHP value for a definition's type (spec 02 §3) and normalises input
 * before it is stored. `null` stays `null` for every type.
 */
final class SettingCaster
{
    public function cast(SettingDefinition $definition, mixed $raw): mixed
    {
        if ($raw === null) {
            return null;
        }

        return match ($definition->type) {
            SettingType::Int => (int) $raw,
            SettingType::Decimal => (float) $raw,
            SettingType::Bool => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            SettingType::MultiEnum, SettingType::Json => is_array($raw) ? $raw : [],
            SettingType::KeywordList => self::keywords($raw),
            SettingType::Time => LocalTime::parse((string) $raw),
            SettingType::TimeRange => TimeRange::from($raw),
            SettingType::Weekdays => new WeekdaySet(is_array($raw) ? $raw : []),
            SettingType::Duration => CarbonInterval::make((string) $raw) ?? CarbonInterval::seconds(0),
            SettingType::Date => CarbonImmutable::createFromFormat('!Y-m-d', (string) $raw, 'UTC') ?: null,
            SettingType::Rrule => new RRule((string) $raw),
            default => is_scalar($raw) ? (string) $raw : $raw,
        };
    }

    /** Canonical stored form of a validated input value. */
    public function normalise(SettingDefinition $definition, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        return match ($definition->type) {
            SettingType::Int => (int) $value,
            SettingType::Decimal => (float) $value,
            SettingType::Bool => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            SettingType::KeywordList => self::keywords($value),
            SettingType::Weekdays => (new WeekdaySet(is_array($value) ? $value : []))->days,
            SettingType::MultiEnum => array_values(array_unique(array_map(strval(...), is_array($value) ? $value : []))),
            SettingType::Time => LocalTime::parse((string) $value)->format(),
            SettingType::TimeRange => TimeRange::from($value)->jsonSerialize(),
            SettingType::Color => strtoupper((string) $value),
            SettingType::Currency => strtoupper((string) $value),
            SettingType::Duration => $this->isoDuration((string) $value),
            SettingType::Email => strtolower(trim((string) $value)),
            SettingType::Json => is_array($value) ? $value : [],
            default => is_string($value) ? trim($value) : $value,
        };
    }

    /** @return list<string> uppercase, trimmed, unique keywords (STOP, YES, NDIO…) */
    public static function keywords(mixed $value): array
    {
        $items = is_array($value) ? $value : preg_split('/[\s,]+/', (string) $value);

        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $k): string => mb_strtoupper(trim((string) $k)), $items ?: []),
            static fn (string $k): bool => $k !== '',
        )));
    }

    private function isoDuration(string $value): string
    {
        $interval = CarbonInterval::make($value);

        return $interval?->spec() ?? $value;
    }
}
