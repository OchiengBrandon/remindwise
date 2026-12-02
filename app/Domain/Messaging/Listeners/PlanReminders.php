<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Listeners;

use App\Domain\Messaging\Support\ReminderPlanner;
use App\Domain\Orders\Events\OrderStageChanged;
use App\Domain\Scheduling\Events\AppointmentChanged;

/** Plans or withdraws reminders when appointments and orders change. */
final readonly class PlanReminders
{
    public function __construct(private ReminderPlanner $planner) {}

    public function appointment(AppointmentChanged $event): void
    {
        $this->planner->forAppointment($event->appointment, $event->event);
    }

    public function order(OrderStageChanged $event): void
    {
        $this->planner->forOrder($event->order, $event->stage);
    }
}
