<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Support;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\Visit;
use App\Support\Clock\Clock;

/** Keeps the denormalised next appointment, last visit, recall date and counters on a person (spec 04 §1). */
final readonly class PersonSchedule
{
    public function __construct(private Clock $clock) {}

    public function refresh(Person $person): void
    {
        $next = Appointment::query()->where('person_id', $person->id)
            ->where('starts_at', '>=', $this->clock->now())
            ->whereIn('status', StatusPipeline::keys('open'))
            ->min('starts_at');
        $lastVisit = Visit::query()->where('person_id', $person->id)->orderByDesc('visited_at')->first();

        $person->forceFill([
            'next_appointment_at' => $next,
            'last_visit_at' => $lastVisit?->visited_at,
            'recall_due_at' => $lastVisit?->recall_due_at,
            'lifetime_visits' => Visit::query()->where('person_id', $person->id)->count(),
            'no_show_count' => Appointment::query()->where('person_id', $person->id)->whereIn('status', StatusPipeline::keys('no_show'))->count(),
        ])->saveQuietly();
    }
}
