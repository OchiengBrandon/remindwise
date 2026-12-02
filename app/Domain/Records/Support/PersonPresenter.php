<?php

declare(strict_types=1);

namespace App\Domain\Records\Support;

use App\Domain\Records\Models\Person;
use App\Support\Facades\Settings;

final class PersonPresenter
{
    /** @return array<string, mixed> */
    public static function row(Person $p): array
    {
        return [
            'id' => $p->id,
            'number' => $p->number,
            'display_name' => $p->display_name,
            'phone' => $p->phone_primary,
            'gender' => $p->gender,
            'date_of_birth' => $p->date_of_birth?->toDateString(),
            'last_visit_at' => $p->last_visit_at?->toIso8601String(),
            'next_appointment_at' => $p->next_appointment_at?->toIso8601String(),
            'recall_due_at' => $p->recall_due_at?->toDateString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Person $p): array
    {
        return [
            ...self::row($p),
            ...$p->only(['title', 'first_name', 'middle_name', 'last_name', 'email', 'national_id', 'preferred_language', 'address_line', 'town', 'source', 'notes', 'status']),
            'phone_primary' => $p->phone_primary,
            'attributes' => (object) ($p->attributes ?? []),
            'lifetime_visits' => $p->lifetime_visits,
            'no_show_count' => $p->no_show_count,
        ];
    }

    /** @return array<string, mixed> */
    public static function formOptions(): array
    {
        return [
            'genders' => Settings::get('records.genders')->array(),
            'sources' => Settings::get('records.sources')->array(),
            'insurance_schemes' => Settings::get('records.insurance_schemes')->array(),
            'languages' => [Settings::get('localisation.locale')->string(), Settings::get('localisation.secondary_locale')->stringOrNull()],
        ];
    }
}
