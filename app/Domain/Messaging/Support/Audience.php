<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Builder;

/**
 * Named audiences for bulk and recurring sends (spec 19 C8 list views). Engine-level keys; the
 * screens label them through translations.
 */
final class Audience
{
    /** @return list<string> */
    public static function keys(): array
    {
        return ['all_people', 'recall_due_30d', 'recall_overdue', 'no_upcoming_appointment', 'birthdays_this_week', 'tomorrow_appointments', 'selected'];
    }

    /**
     * @param  list<string>  $selected  person ids for `selected`
     * @return Builder<Person>
     */
    public static function query(string $key, array $selected = []): Builder
    {
        $now = resolve(Clock::class)->now();
        $q = Person::query()->where('status', 'active')->whereNotNull('phone_primary_hash');

        return match ($key) {
            'recall_due_30d' => $q->whereBetween('recall_due_at', [$now->toDateString(), $now->addDays(30)->toDateString()]),
            'recall_overdue' => $q->where('recall_due_at', '<', $now->toDateString())->where(fn (Builder $w) => $w->whereNull('next_appointment_at')->orWhere('next_appointment_at', '<', $now)),
            'no_upcoming_appointment' => $q->where(fn (Builder $w) => $w->whereNull('next_appointment_at')->orWhere('next_appointment_at', '<', $now)),
            'birthdays_this_week' => $q->whereIn('id', Person::query()->whereNotNull('date_of_birth')->get(['id', 'date_of_birth'])
                ->filter(fn (Person $p): bool => $p->date_of_birth !== null && $p->date_of_birth->setYear((int) $now->format('Y'))->between($now->startOfDay(), $now->addDays(7)->endOfDay()))
                ->pluck('id')->all()),
            'tomorrow_appointments' => $q->whereHas('appointments', fn (Builder $a) => $a->whereBetween('starts_at', [$now->addDay()->startOfDay(), $now->addDay()->endOfDay()])->whereIn('status', StatusPipeline::keys('open'))),
            'selected' => $q->whereIn('id', $selected),
            default => $q,
        };
    }
}
