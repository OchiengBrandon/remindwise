<?php

declare(strict_types=1);

namespace App\Domain\Dashboard\Support;

use App\Domain\Messaging\Models\Message;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Day-by-day figures for the dashboard charts, counted in the workspace time zone.
 * Only the columns needed are loaded, so a busy clinic's fortnight stays cheap.
 */
final readonly class DashboardSeries
{
    /** Days shown in the trend charts; the delta compares the latest half with the half before. */
    public const int TREND_DAYS = 14;

    /** Days ahead shown in the bookings chart. */
    public const int AHEAD_DAYS = 7;

    /** Message states that count as having left the system. */
    public const array SENT = ['submitted', 'sent', 'delivered', 'failed', 'rejected', 'expired'];

    public const array FAILED = ['failed', 'rejected', 'expired'];

    /**
     * @return list<array{date: string, appointments: int, sent: int, delivered: int, failed: int}>
     */
    public function trend(CarbonImmutable $today, string $tz): array
    {
        $from = $today->subDays(self::TREND_DAYS - 1);
        $days = [];
        for ($i = 0; $i < self::TREND_DAYS; $i++) {
            $days[$from->addDays($i)->toDateString()] = ['date' => $from->addDays($i)->toDateString(), 'appointments' => 0, 'sent' => 0, 'delivered' => 0, 'failed' => 0];
        }
        $range = [$from->utc(), $today->endOfDay()->utc()];

        Appointment::query()->whereBetween('starts_at', $range)->whereNotIn('status', StatusPipeline::keys('cancelled'))
            ->toBase()->select(['id', 'starts_at'])->lazyById(column: 'id')
            ->each(function (object $row) use (&$days, $tz): void {
                $day = $this->localDay($row->starts_at, $tz);
                if (isset($days[$day])) {
                    $days[$day]['appointments']++;
                }
            });

        Message::query()->whereBetween('created_at', $range)->whereIn('status', self::SENT)
            ->toBase()->select(['id', 'created_at', 'status'])->lazyById(column: 'id')
            ->each(function (object $row) use (&$days, $tz): void {
                $day = $this->localDay($row->created_at, $tz);
                if (! isset($days[$day])) {
                    return;
                }
                $days[$day]['sent']++;
                $days[$day]['delivered'] += $row->status === 'delivered' ? 1 : 0;
                $days[$day]['failed'] += in_array($row->status, self::FAILED, true) ? 1 : 0;
            });

        return array_values($days);
    }

    /**
     * Open bookings for today and the days ahead, split by whether the patient has confirmed.
     *
     * @return list<array{date: string, confirmed: int, pending: int}>
     */
    public function ahead(CarbonImmutable $today, string $tz): array
    {
        $days = [];
        for ($i = 0; $i < self::AHEAD_DAYS; $i++) {
            $days[$today->addDays($i)->toDateString()] = ['date' => $today->addDays($i)->toDateString(), 'confirmed' => 0, 'pending' => 0];
        }

        Appointment::query()->whereBetween('starts_at', [$today->utc(), $today->addDays(self::AHEAD_DAYS - 1)->endOfDay()->utc()])
            ->whereIn('status', StatusPipeline::keys('open'))
            ->toBase()->select(['id', 'starts_at', 'confirmation_status'])->lazyById(column: 'id')
            ->each(function (object $row) use (&$days, $tz): void {
                $day = $this->localDay($row->starts_at, $tz);
                if (isset($days[$day])) {
                    $days[$day][$row->confirmation_status === 'confirmed' ? 'confirmed' : 'pending']++;
                }
            });

        return array_values($days);
    }

    private function localDay(mixed $utc, string $tz): string
    {
        $time = $utc instanceof CarbonInterface ? $utc : CarbonImmutable::parse((string) $utc, 'UTC');

        return $time->setTimezone($tz)->toDateString();
    }
}
