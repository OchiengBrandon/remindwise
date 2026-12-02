<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Jobs\DispatchDueMessages;
use App\Domain\Messaging\Models\RecurringSchedule;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Clock\Clock;
use App\Support\Phone\PhoneNormalizer;
use App\Support\Time\LocalTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Bus;
use RRule\RRule;
use Throwable;

/**
 * Recurring sends (spec 09): occurrences come from the RRULE at the local send time; each run
 * messages its audience once (idempotency key per schedule, run and person).
 */
final readonly class RecurringRunner
{
    public const string SOURCE = 'recurring';

    public function __construct(private QueueMessage $queue, private Clock $clock, private CurrentTenant $tenant) {}

    /**
     * Next occurrences strictly after `$after`, in UTC.
     *
     * @return list<CarbonImmutable>
     */
    public function occurrences(string $rrule, string $sendTime, CarbonImmutable $after, int $count = 5): array
    {
        $tz = $this->tenant->timezone();
        $localAfter = $after->setTimezone($tz);
        try {
            $rule = new RRule($rrule, $localAfter->startOfDay()->toDateTimeImmutable());
        } catch (Throwable) {
            return [];
        }

        $time = LocalTime::parse($sendTime);
        $out = [];
        foreach ($rule as $occurrence) {
            $at = $time->on(CarbonImmutable::instance($occurrence)->setTimezone($tz)->startOfDay());
            if ($at->greaterThan($localAfter)) {
                $out[] = $at->utc();
            }
            if (count($out) >= $count) {
                break;
            }
        }

        return $out;
    }

    public function schedule(RecurringSchedule $schedule): void
    {
        $schedule->next_run_at = $schedule->is_active ? ($this->occurrences($schedule->rrule, $schedule->send_time, $this->clock->now(), 1)[0] ?? null) : null;
        $schedule->save();
    }

    /** Runs every due schedule of the current workspace. */
    public function runDue(): int
    {
        $sent = 0;
        RecurringSchedule::query()->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', $this->clock->now())->each(function (RecurringSchedule $schedule) use (&$sent): void {
            $run = $schedule->next_run_at ?? $this->clock->now();
            Audience::query($schedule->audience)->chunkById(200, function ($people) use ($schedule, $run, &$sent): void {
                foreach ($people as $person) {
                    if (PhoneNormalizer::e164($person->phone_primary) === null) {
                        continue;
                    }
                    $this->queue->handle([
                        'person' => $person, 'template_key' => $schedule->template_key, 'category' => $schedule->category,
                        'source_type' => self::SOURCE, 'source_id' => $schedule->id, 'defer_dispatch' => true,
                        'idempotency_key' => "recurring:{$schedule->id}:{$run->getTimestamp()}:{$person->id}",
                    ]);
                    $sent++;
                }
            });
            $schedule->last_run_at = $run;
            $schedule->next_run_at = $this->occurrences($schedule->rrule, $schedule->send_time, $run, 1)[0] ?? null;
            $schedule->save();
        });

        if ($sent > 0) {
            Bus::dispatch((new DispatchDueMessages)->onQueue('sms'));
        }

        return $sent;
    }
}
