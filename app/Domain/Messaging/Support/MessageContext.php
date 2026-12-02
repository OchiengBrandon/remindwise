<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Support\Facades\Settings;

/**
 * Variables available to templates (spec 08 §3): business.*, person.*, appointment.*, order.*,
 * reply_keywords.*. Clinical data is never included.
 */
final class MessageContext
{
    /** @return array<string, mixed> */
    public static function build(?Person $person = null, ?Appointment $appointment = null, ?Order $order = null, ?string $locale = null): array
    {
        $tenant = resolve(CurrentTenant::class)->get();
        $locale ??= $person->preferred_language ?? Settings::get('localisation.locale')->string();
        $business = Settings::get('general.business_name')->stringOrNull() ?? $tenant?->name;
        $appointment?->loadMissing('type', 'practitioner');

        return [
            'locale' => $locale,
            'business' => [
                'name' => $business,
                'phone' => Settings::get('general.support_phone')->stringOrNull(),
                'website' => Settings::get('general.website')->stringOrNull(),
                'address' => Settings::get('general.address')->stringOrNull(),
                'timezone' => resolve(CurrentTenant::class)->timezone(),
                'date_format' => Settings::get('localisation.date_format')->string(),
                'time_format' => Settings::get('localisation.time_format')->string(),
            ],
            'person' => $person instanceof Person ? [
                'first_name' => $person->first_name,
                'last_name' => $person->last_name,
                'name' => $person->display_name,
                'number' => $person->number,
                'recall_due_at' => $person->recall_due_at?->toDateString(),
            ] : [],
            'appointment' => $appointment instanceof Appointment ? [
                'date' => $appointment->starts_at->toIso8601String(),
                'time' => $appointment->starts_at->toIso8601String(),
                'starts_at' => $appointment->starts_at->toIso8601String(),
                'type' => $appointment->type?->label($locale),
                'prep' => $appointment->type?->prep_instructions[$locale] ?? $appointment->type?->prep_instructions['en'] ?? '',
                'practitioner' => $appointment->practitioner?->name,
            ] : [],
            'order' => $order instanceof Order ? [
                'number' => $order->number,
                'total' => number_format($order->total_minor / 100, 2),
                'balance' => number_format($order->balanceMinor() / 100, 2),
                'currency' => $order->currency,
                ...array_filter((array) ($order->attributes ?? []), is_scalar(...)),
            ] : [],
            'reply_keywords' => [
                'confirm' => Settings::get('messaging.confirm.keywords')->list()[0] ?? '',
                'decline' => Settings::get('messaging.decline.keywords')->list()[0] ?? '',
                'reschedule' => Settings::get('messaging.reschedule.keywords')->list()[0] ?? '',
                'opt_out' => Settings::get('messaging.opt_out.keywords')->list()[0] ?? '',
            ],
        ];
    }

    /**
     * Sample context for previews and the variable picker.
     *
     * @return array<string, mixed>
     */
    public static function sample(): array
    {
        $ctx = self::build();
        $ctx['person'] = ['first_name' => 'Amina', 'last_name' => 'Wanjiru', 'name' => 'Amina Wanjiru', 'number' => 'P-2026-00042', 'recall_due_at' => now()->addMonth()->toDateString()];
        $ctx['appointment'] = ['date' => now()->addDays(2)->setTime(10, 30)->toIso8601String(), 'time' => now()->addDays(2)->setTime(10, 30)->toIso8601String(), 'starts_at' => now()->addDays(2)->toIso8601String(), 'type' => 'Eye examination', 'prep' => 'Bring your current glasses.', 'practitioner' => 'Dr. Otieno'];
        $ctx['order'] = ['number' => 'SO-2026-00017', 'total' => '15,000.00', 'balance' => '5,000.00', 'currency' => Settings::get('localisation.currency')->string()];

        return $ctx;
    }
}
