<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Safe variable renderer (spec 08 §3): `{{path|filter:"arg"}}` over a plain array context. No code is
 * executed; unknown variables render empty (and are reported by `unknown()` for the linter).
 * Filters: date, time, upper, lower, title, default, first_word, truncate.
 */
final class TemplateRenderer
{
    private const string PATTERN = '/\{\{\s*([a-zA-Z0-9_.]+)((?:\s*\|\s*[a-z_]+(?::"[^"]*")?)*)\s*\}\}/';

    /**
     * @param  array<string, mixed>  $context
     * @param  bool  $escape  HTML-escape filled values (email HTML bodies)
     */
    public static function render(string $template, array $context, bool $escape = false): string
    {
        return (string) preg_replace_callback(self::PATTERN, static function (array $m) use ($context, $escape): string {
            $value = data_get($context, $m[1]);
            preg_match_all('/\|\s*([a-z_]+)(?::"([^"]*)")?/', $m[2], $filters, PREG_SET_ORDER);

            foreach ($filters as $f) {
                $value = self::filter($f[1], $value, $f[2] ?? null, $context);
            }

            $out = is_scalar($value) ? (string) $value : (is_array($value) ? implode(', ', array_map(strval(...), array_filter($value, is_scalar(...)))) : '');

            return $escape ? e($out) : $out;
        }, $template);
    }

    /**
     * Variables used by a template that the context cannot fill.
     *
     * @param  array<string, mixed>  $sample
     * @return list<string>
     */
    public static function unknown(string $template, array $sample): array
    {
        preg_match_all(self::PATTERN, $template, $m);

        return array_values(array_unique(array_filter($m[1], static fn (string $path): bool => data_get($sample, $path, '__missing__') === '__missing__')));
    }

    private static function localDate(string $value, string $tz, string $locale): CarbonImmutable
    {
        $date = CarbonImmutable::parse($value)->setTimezone($tz);
        $localised = $date->locale($locale);

        return $localised instanceof CarbonImmutable ? $localised : $date;
    }

    /** @param array<string, mixed> $context */
    private static function filter(string $name, mixed $value, ?string $arg, array $context): mixed
    {
        $tz = (string) data_get($context, 'business.timezone', 'UTC');

        try {
            return match ($name) {
                'date' => $value ? self::localDate((string) $value, $tz, (string) data_get($context, 'locale', 'en'))->translatedFormat($arg ?? (string) data_get($context, 'business.date_format', 'd M Y')) : '',
                'time' => $value ? CarbonImmutable::parse((string) $value)->setTimezone($tz)->format($arg ?? (string) data_get($context, 'business.time_format', 'H:i')) : '',
                'upper' => mb_strtoupper((string) $value),
                'lower' => mb_strtolower((string) $value),
                'title' => Str::title((string) $value),
                'default' => ($value === null || $value === '') ? $arg : $value,
                'first_word' => Str::before(trim((string) $value), ' '),
                'truncate' => Str::limit((string) $value, (int) ($arg ?? 30), ''),
                default => $value,
            };
        } catch (Throwable) {
            return '';
        }
    }
}
