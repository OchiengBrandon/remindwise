<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Actions;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Events\AppointmentChanged;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\Visit;
use App\Domain\Scheduling\Support\PersonSchedule;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Support\Clock\Clock;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Moves an appointment through the status pipeline. Completing it records a visit whose recall date
 * comes from the appointment type's recall interval (spec 05 §3 visits).
 */
final readonly class ChangeAppointmentStatus
{
    public function __construct(private PersonSchedule $schedule, private Clock $clock) {}

    public function handle(Appointment $appointment, string $status, ?string $reason = null, ?string $recallInterval = null): Appointment
    {
        $stage = StatusPipeline::stageOf($status) ?? throw new InvalidArgumentException("Unknown status [{$status}].");
        $now = $this->clock->now();

        return DB::transaction(function () use ($appointment, $status, $stage, $now, $reason, $recallInterval): Appointment {
            $appointment->status = $status;
            match ($stage) {
                'completed' => $appointment->completed_at = $now,
                'no_show' => $appointment->no_show_marked_at = $now,
                'cancelled' => $appointment->cancellation_reason = $reason,
                default => null,
            };
            if (StatusPipeline::flag($status, 'checks_in') && $appointment->checked_in_at === null) {
                $appointment->checked_in_at = $now;
            }
            if (StatusPipeline::flag($status, 'confirms')) {
                $appointment->confirmation_status = 'confirmed';
            }
            $appointment->save();

            if ($stage === 'completed' && ! Visit::query()->where('appointment_id', $appointment->id)->exists()) {
                $appointment->loadMissing('type');
                $interval = $recallInterval ?? $appointment->type?->recall_interval;
                Visit::query()->create([
                    'branch_id' => $appointment->branch_id,
                    'person_id' => $appointment->person_id,
                    'appointment_id' => $appointment->id,
                    'visit_type_key' => $appointment->type?->key,
                    'visited_at' => $now,
                    'primary_user_id' => $appointment->primary_user_id,
                    'recall_interval' => $interval,
                    'recall_due_at' => $interval !== null ? $now->add(CarbonInterval::make($interval) ?? CarbonInterval::year())->toDateString() : null,
                ]);
            }

            $this->schedule->refresh(Person::query()->findOrFail($appointment->person_id));
            event(new AppointmentChanged($appointment, $stage === 'open' ? 'status_changed' : $stage));

            return $appointment;
        });
    }
}
