<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Actions;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Events\AppointmentChanged;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Domain\Scheduling\Support\PersonSchedule;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Models\User;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Books a new appointment or edits / reschedules an existing one (spec 05 §3 reschedule flow). */
final readonly class SaveAppointment
{
    public function __construct(private PersonSchedule $schedule) {}

    /** @param array<string, mixed> $data validated AppointmentRequest fields */
    public function handle(array $data, ?Appointment $appointment = null): Appointment
    {
        $type = is_string($data['appointment_type_id'] ?? null) ? AppointmentType::query()->findOrFail($data['appointment_type_id']) : null;
        $start = CarbonImmutable::parse((string) $data['starts_at'])->utc();
        $minutes = $data['duration_minutes'] ?? $type?->duration_minutes;
        $end = $start->addMinutes(is_numeric($minutes) ? (int) $minutes : Settings::get('scheduling.slot_minutes')->int());
        $user = Auth::guard('web')->user();

        return DB::transaction(function () use ($data, $appointment, $type, $start, $end, $user): Appointment {
            $isNew = ! $appointment instanceof Appointment;
            $moved = ! $isNew && ! $appointment->starts_at->equalTo($start);

            $appointment ??= new Appointment([
                'status' => StatusPipeline::initial(),
                'confirmation_status' => 'pending',
                'source' => 'staff',
                'booked_by' => $user instanceof User ? $user->id : null,
            ]);
            $appointment->fill([
                'person_id' => $data['person_id'],
                'appointment_type_id' => $type?->id,
                'primary_user_id' => $data['primary_user_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? $appointment->branch_id,
                'starts_at' => $start,
                'ends_at' => $end,
                'notes' => $data['notes'] ?? null,
            ]);
            if ($moved) {
                $appointment->confirmation_status = 'pending';
            }
            $appointment->save();

            $this->schedule->refresh(Person::query()->findOrFail($appointment->person_id));
            if ($isNew || $moved) {
                event(new AppointmentChanged($appointment, $isNew ? 'booked' : 'rescheduled'));
            }

            return $appointment;
        });
    }
}
