<?php

declare(strict_types=1);

namespace Database\Seeders\Packs;

use App\Domain\Messaging\Models\RecurringSchedule;
use App\Domain\Messaging\Models\ReminderRule;
use App\Domain\Messaging\Support\RecurringRunner;

/**
 * Eye clinic reminders and recurring sends (spec 19 C11/C12) as editable rows. Offsets are minutes
 * from the trigger moment; `send_time` pins the send to that local time on the resulting day.
 */
final class EyeClinicAutomations
{
    public function apply(): void
    {
        $rules = [
            ['Booking confirmation', 'appointment.booked', 0, null, 'appt_booked', 'transactional'],
            ['Reminder 2 days before', 'appointment.before', -2880, '09:00', 'appt_reminder_2d', 'reminder'],
            ['Reminder on the day', 'appointment.before', 0, '07:30', 'appt_reminder_same_day', 'reminder'],
            ['Rescheduled notice', 'appointment.rescheduled', 0, null, 'appt_reschedule_ack', 'transactional'],
            ['Cancellation notice', 'appointment.cancelled', 0, null, 'appt_cancelled', 'transactional'],
            ['Missed appointment follow-up', 'appointment.no_show', 120, null, 'no_show_followup', 'reminder'],
            ['Feedback after visit', 'appointment.completed', 180, null, 'feedback_survey', 'survey'],
            ['Spectacles ready', 'order.ready', 0, null, 'specs_ready', 'transactional'],
            ['Uncollected after 7 days', 'order.ready', 10080, '10:00', 'specs_uncollected_7d', 'reminder'],
            ['Uncollected after 30 days', 'order.ready', 43200, '10:00', 'specs_uncollected_30d', 'reminder'],
            ['Recall 14 days before due', 'person.recall_due', -20160, '09:00', 'annual_recall', 'reminder'],
            ['Birthday wishes', 'person.birthday', 0, '08:30', 'birthday', 'marketing'],
        ];
        foreach ($rules as $i => [$name, $trigger, $offset, $time, $template, $category]) {
            ReminderRule::query()->firstOrCreate(['name' => $name], [
                'trigger' => $trigger, 'offset_minutes' => $offset, 'send_time' => $time, 'template_key' => $template,
                'category' => $category, 'is_active' => true, 'sort_order' => $i * 10,
            ]);
        }

        $schedule = RecurringSchedule::query()->firstOrCreate(['name' => 'Overdue recalls — monthly nudge'], [
            'rrule' => 'FREQ=MONTHLY;BYMONTHDAY=1', 'send_time' => '09:00', 'audience' => 'recall_overdue',
            'template_key' => 'recall_second_notice', 'category' => 'reminder', 'is_active' => true,
        ]);
        if ($schedule->next_run_at === null) {
            resolve(RecurringRunner::class)->schedule($schedule);
        }
    }
}
