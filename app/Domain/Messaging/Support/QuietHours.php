<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Settings\Services\ScopedSettings;
use App\Support\Time\LocalTime;
use Carbon\CarbonImmutable;

/** Quiet hours (spec 02 §6 messaging.quiet_hours.*): returns the earliest allowed send time. */
final class QuietHours
{
    public static function applies(ScopedSettings $settings, string $category): bool
    {
        return $settings->get('messaging.quiet_hours.enabled')->bool()
            && in_array($category, $settings->get('messaging.quiet_hours.categories')->list(), true);
    }

    /** `$at` moved to the end of the quiet window when it falls inside one (in the business timezone). */
    public static function nextAllowed(ScopedSettings $settings, CarbonImmutable $at, string $timezone): CarbonImmutable
    {
        $window = $settings->get('messaging.quiet_hours.window')->timeRange();
        $days = $settings->get('messaging.quiet_hours.days')->weekdays();
        $local = $at->setTimezone($timezone);
        $time = new LocalTime((int) $local->format('G'), (int) $local->format('i'));

        if (! $days->includes($local) || ! $window->contains($time)) {
            return $at;
        }

        $end = $window->end->on($local->startOfDay());
        if ($end->lessThanOrEqualTo($local)) {
            $end = $end->addDay();
        }

        return $end->utc();
    }
}
