<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Messaging\Models\ReminderRule;
use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Time\LocalTime;
use Carbon\CarbonImmutable;

/**
 * Turns reminder rules into scheduled messages (spec 19 C11, simplified to rules). Triggers:
 * appointment.booked | .before | .rescheduled | .cancelled | .no_show | .completed, order.ready,
 * person.recall_due, person.birthday. Idempotency keys make planning repeatable.
 */
final readonly class ReminderPlanner
{
    public const string SOURCE = 'reminder_rule';

    private const int DATE_GRACE_MINUTES = 1440;

    public function __construct(private QueueMessage $queue, private Clock $clock, private CurrentTenant $tenant) {}

    /** @return list<string> triggers the engine understands */
    public static function triggers(): array
    {
        return ['appointment.booked', 'appointment.before', 'appointment.rescheduled', 'appointment.cancelled', 'appointment.no_show', 'appointment.completed', 'order.ready', 'person.recall_due', 'person.birthday'];
    }

    public function forAppointment(Appointment $appointment, string $event): void
    {
        $appointment->loadMissing('person');
        $person = $appointment->person;
        if ($person === null) {
            return;
        }

        if (in_array($event, ['rescheduled', 'cancelled', 'no_show', 'completed'], true)) {
            $this->withdraw('appointment', $appointment->id);
        }

        $version = (string) $appointment->starts_at->getTimestamp();
        if (in_array($event, ['booked', 'rescheduled'], true)) {
            foreach ($this->rules('appointment.before') as $rule) {
                $this->plan($rule, $person, $this->at($appointment->starts_at, $rule), 'appointment', $appointment->id, $version, ['appointment' => $appointment]);
            }
        }

        foreach ($this->rules('appointment.'.$event) as $rule) {
            $this->plan($rule, $person, $this->at($this->clock->now(), $rule), 'appointment', $appointment->id, $version.':'.$event, ['appointment' => $appointment]);
        }
    }

    public function forOrder(Order $order, string $stage): void
    {
        if ($stage !== 'ready') {
            $this->withdraw('order', $order->id);

            return;
        }

        $order->loadMissing('person');
        if ($order->person === null) {
            return;
        }
        foreach ($this->rules('order.ready') as $rule) {
            $this->plan($rule, $order->person, $this->at($order->ready_at ?? $this->clock->now(), $rule), 'order', $order->id, (string) ($order->ready_at?->getTimestamp() ?? 0), ['order' => $order]);
        }
    }

    /** Date-based rules for one workspace; safe to run often. */
    public function scanDates(): int
    {
        $planned = 0;
        $today = $this->clock->now($this->tenant->timezone())->startOfDay();

        foreach ($this->rules('person.recall_due') as $rule) {
            // Window: people whose send moment falls within the next day.
            $from = $today->subMinutes($rule->offset_minutes)->subDay();
            $to = $today->subMinutes($rule->offset_minutes)->addDay();
            Person::query()->whereBetween('recall_due_at', [$from->toDateString(), $to->toDateString()])
                ->where(fn ($q) => $q->whereNull('next_appointment_at')->orWhere('next_appointment_at', '<', $this->clock->now()))
                ->each(function (Person $p) use ($rule, &$planned): void {
                    $due = CarbonImmutable::parse((string) $p->recall_due_at?->toDateString(), $this->tenant->timezone());
                    $planned += $this->plan($rule, $p, $this->at($due, $rule), 'person', $p->id, 'recall:'.$due->toDateString(), [], self::DATE_GRACE_MINUTES) ? 1 : 0;
                });
        }

        foreach ($this->rules('person.birthday') as $rule) {
            Person::query()->whereNotNull('date_of_birth')->each(function (Person $p) use ($rule, $today, &$planned): void {
                $birthday = $p->date_of_birth?->setYear((int) $today->format('Y'));
                if ($birthday !== null && $birthday->isSameDay($today->addMinutes($rule->offset_minutes))) {
                    $at = $this->at(CarbonImmutable::parse($birthday->toDateString(), $this->tenant->timezone()), $rule);
                    $planned += $this->plan($rule, $p, $at, 'person', $p->id, 'birthday:'.$today->format('Y'), [], self::DATE_GRACE_MINUTES) ? 1 : 0;
                }
            });
        }

        return $planned;
    }

    /** Cancels reminders still waiting for a subject (reschedule, cancel, collect). */
    public function withdraw(string $subjectType, string $subjectId): int
    {
        $pending = Message::query()->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->where('source_type', self::SOURCE)->whereIn('status', ['scheduled', 'queued'])->get();
        foreach ($pending as $message) {
            $message->forceFill(['status' => 'cancelled'])->save();
            MessageEvent::query()->create(['message_id' => $message->id, 'type' => 'cancelled', 'at' => $this->clock->now(), 'data' => ['reason' => 'subject_changed']]);
        }

        return $pending->count();
    }

    /**
     * Moment = base + offset; with a send time, that local time on the resulting day.
     */
    private function at(CarbonImmutable $base, ReminderRule $rule): CarbonImmutable
    {
        $tz = $this->tenant->timezone();
        $at = $base->setTimezone($tz)->addMinutes($rule->offset_minutes);
        if ($rule->send_time !== null && $rule->send_time !== '') {
            $at = LocalTime::parse($rule->send_time)->on($at->startOfDay());
        }

        return $at->utc();
    }

    /** @param array{appointment?: Appointment, order?: Order} $context */
    private function plan(ReminderRule $rule, Person $person, CarbonImmutable $at, string $subjectType, string $subjectId, string $version, array $context, int $graceMinutes = 30): bool
    {
        // Never send something that was due long ago (e.g. a 2-day reminder for tomorrow's booking);
        // date rules keep a day of grace so a scan later the same day still sends them.
        if ($at->lessThan($this->clock->now()->subMinutes($graceMinutes))) {
            return false;
        }
        $key = "rule:{$rule->id}:{$subjectType}:{$subjectId}:{$version}";
        if (Message::query()->where('idempotency_key', $key)->exists()) {
            return false;
        }

        $this->queue->handle([
            'person' => $person,
            'template_key' => $rule->template_key,
            'category' => $rule->category,
            'source_type' => self::SOURCE,
            'source_id' => $rule->id,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'scheduled_for' => $at->greaterThan($this->clock->now()) ? $at : null,
            'idempotency_key' => $key,
            ...$context,
        ]);

        return true;
    }

    /** @return iterable<ReminderRule> */
    private function rules(string $trigger): iterable
    {
        return ReminderRule::query()->where('trigger', $trigger)->where('is_active', true)->orderBy('sort_order')->get();
    }
}
