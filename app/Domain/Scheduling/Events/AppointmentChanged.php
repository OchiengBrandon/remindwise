<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Events;

use App\Domain\Scheduling\Models\Appointment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * appointment.booked / .rescheduled / .status_changed / .cancelled / .no_show / .completed (spec 05 §4).
 * Reminder rules listen to plan or withdraw messages.
 */
final class AppointmentChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Appointment $appointment, public readonly string $event) {}
}
