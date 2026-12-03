<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Support;

use App\Domain\Integrations\Connectors\CalendarConnector;
use App\Domain\Integrations\Data\RemoteEvent;
use App\Domain\Integrations\Jobs\PushAppointmentToCalendar;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLink;
use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Actions\SaveAppointment;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Support\Clock\Clock;

/**
 * Applies calendar-side edits to linked appointments using the connection's conflict policy:
 * `calendar_wins` moves/cancels the appointment, `remindwise_wins` re-sends the booked version.
 * Events not created by this system are ignored.
 */
final readonly class CalendarSync
{
    public function __construct(private SaveAppointment $save, private ChangeAppointmentStatus $status, private Clock $clock) {}

    /**
     * @param  list<RemoteEvent>  $events
     * @return array<string, int>
     */
    public function apply(IntegrationConnection $connection, CalendarConnector $connector, array $events): array
    {
        $stats = ['moved' => 0, 'cancelled' => 0, 'restored' => 0, 'unchanged' => 0];
        $calendarWins = $connection->setting('conflict', 'calendar_wins') === 'calendar_wins';

        foreach ($events as $event) {
            $link = IntegrationLink::query()->where('connection_id', $connection->id)->where('local_type', CalendarConnector::LINK_TYPE)
                ->where(fn ($q) => $q->where('remote_id', $event->id)->when($event->appointmentId !== null, fn ($q) => $q->orWhere('local_id', $event->appointmentId)))
                ->first();
            $appointment = $link !== null ? Appointment::query()->whereKey($link->local_id)->first() : null;
            if ($link === null || $appointment === null || StatusPipeline::stageOf($appointment->status) !== 'open') {
                continue;
            }

            if ($event->cancelled) {
                if ($calendarWins && ($cancelled = StatusPipeline::firstOf('cancelled')) !== null) {
                    $link->delete();
                    $this->status->handle($appointment, $cancelled, __('Cancelled in the linked calendar.'));
                    $stats['cancelled']++;
                } else {
                    $link->delete();
                    dispatch(new PushAppointmentToCalendar($connection->id, $appointment->id));
                    $stats['restored']++;
                }

                continue;
            }

            $moved = $event->startsAt !== null && $event->endsAt !== null
                && (! $event->startsAt->equalTo($appointment->starts_at) || ! $event->endsAt->equalTo($appointment->ends_at));
            if (! $moved) {
                $stats['unchanged']++;

                continue;
            }
            if ($calendarWins) {
                $this->save->handle([
                    'person_id' => $appointment->person_id,
                    'appointment_type_id' => $appointment->appointment_type_id,
                    'primary_user_id' => $appointment->primary_user_id,
                    'branch_id' => $appointment->branch_id,
                    'notes' => $appointment->notes,
                    'starts_at' => $event->startsAt->toIso8601String(),
                    'duration_minutes' => max(1, (int) $event->startsAt->diffInMinutes($event->endsAt, true)),
                ], $appointment);
                $link->forceFill(['remote_version' => $event->version, 'synced_at' => $this->clock->now()])->save();
                $stats['moved']++;
            } else {
                dispatch(new PushAppointmentToCalendar($connection->id, $appointment->id));
                $stats['restored']++;
            }
        }

        return $stats;
    }
}
