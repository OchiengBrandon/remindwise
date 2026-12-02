<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Support;

use App\Domain\Identity\Models\Membership;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Models\User;
use App\Support\Facades\Settings;

final class AppointmentPresenter
{
    /** @return array<string, mixed> */
    public static function row(Appointment $a): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $a->id,
            'person_id' => $a->person_id,
            'person_name' => $a->person?->display_name,
            'person_phone' => $a->person?->phone_primary,
            'type_id' => $a->appointment_type_id,
            'type' => $a->type?->label($locale),
            'color' => $a->type?->color,
            'practitioner_id' => $a->primary_user_id,
            'practitioner' => $a->practitioner?->name,
            'starts_at' => $a->starts_at->toIso8601String(),
            'ends_at' => $a->ends_at->toIso8601String(),
            'duration_minutes' => (int) $a->starts_at->diffInMinutes($a->ends_at),
            'status' => $a->status,
            'confirmation_status' => $a->confirmation_status,
            'notes' => $a->notes,
        ];
    }

    /** @return array<string, mixed> shared form/board options */
    public static function options(): array
    {
        $locale = app()->getLocale();

        return [
            'types' => AppointmentType::query()->where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn (AppointmentType $t): array => ['id' => $t->id, 'name' => $t->label($locale), 'duration_minutes' => $t->duration_minutes, 'color' => $t->color])->all(),
            'statuses' => StatusPipeline::all(),
            'practitioners' => User::query()->whereIn('id', Membership::query()->where('status', 'active')->select('user_id'))->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u): array => ['id' => $u->id, 'name' => $u->name])->all(),
            'cancellation_reasons' => Settings::get('scheduling.cancellation_reasons')->array(),
        ];
    }
}
