<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Carbon\CarbonInterval;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Marks booked/confirmed appointments with no check-in past `scheduling.no_show_grace` as no-shows (spec 05 §3). */
#[Signature('remindwise:no-show-sweep')]
#[Description('Mark missed appointments as no-shows')]
final class NoShowSweepCommand extends Command
{
    public function handle(CurrentTenant $current, ChangeAppointmentStatus $change, Clock $clock): int
    {
        $marked = 0;
        Tenant::query()->where('status', 'active')->each(function (Tenant $tenant) use ($current, $change, $clock, &$marked): void {
            try {
                $current->runAs($tenant, function () use ($change, $clock, &$marked): void {
                    $noShow = StatusPipeline::firstOf('no_show');
                    if ($noShow === null) {
                        return;
                    }
                    $grace = CarbonInterval::make(Settings::get('scheduling.no_show_grace')->duration()->spec()) ?? CarbonInterval::minutes(30);
                    Appointment::query()->whereNull('checked_in_at')
                        ->whereIn('status', array_values(array_filter(StatusPipeline::keys('open'), static fn (string $s): bool => $s === StatusPipeline::initial() || StatusPipeline::flag($s, 'confirms'))))
                        ->where('starts_at', '<', $clock->now()->sub($grace))
                        ->where('starts_at', '>', $clock->now()->subDays(2))
                        ->each(function (Appointment $a) use ($change, $noShow, &$marked): void {
                            $change->handle($a, $noShow);
                            $marked++;
                        });
                });
            } catch (Throwable $e) {
                report($e);
            }
        });
        $this->components->info("{$marked} marked as no-show.");

        return self::SUCCESS;
    }
}
