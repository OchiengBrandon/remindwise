<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Http\Controllers;

use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Actions\SaveAppointment;
use App\Domain\Scheduling\Http\Requests\AppointmentRequest;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\AppointmentPresenter;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Calendar (day / week), Today board, booking, reschedule and status changes (spec 05 §3). */
final class AppointmentController extends Controller
{
    public function calendar(Request $request, Clock $clock, CurrentTenant $tenant): Response
    {
        Gate::authorize('appointments.manage');
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'view' => ['nullable', 'in:day,week']]);
        $tz = $tenant->timezone();
        $view = $data['view'] ?? 'week';
        $anchor = isset($data['date']) ? CarbonImmutable::parse($data['date'], $tz) : $clock->now($tz)->startOfDay();
        $firstDay = Settings::get('localisation.first_day_of_week')->int();
        $from = $view === 'day' ? $anchor->startOfDay() : $anchor->startOfWeek($firstDay % 7);
        $to = $view === 'day' ? $from->endOfDay() : $from->addDays(6)->endOfDay();

        return Inertia::render('appointments/calendar', [
            'view' => $view,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'timezone' => $tz,
            'appointments' => $this->between($from->utc(), $to->utc()),
            'options' => AppointmentPresenter::options(),
        ]);
    }

    public function today(Clock $clock, CurrentTenant $tenant): Response
    {
        Gate::authorize('appointments.manage');
        $tz = $tenant->timezone();
        $start = $clock->now($tz)->startOfDay();

        return Inertia::render('appointments/today', [
            'date' => $start->toDateString(),
            'appointments' => $this->between($start->utc(), $start->endOfDay()->utc()),
            'options' => AppointmentPresenter::options(),
        ]);
    }

    public function store(AppointmentRequest $request, SaveAppointment $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':term booked.', ['term' => Settings::get('terminology.appointment.one')->string()])]);

        return back();
    }

    public function update(AppointmentRequest $request, Appointment $appointment, SaveAppointment $save): RedirectResponse
    {
        $save->handle($request->validated(), $appointment);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function status(Request $request, Appointment $appointment, ChangeAppointmentStatus $change): RedirectResponse
    {
        Gate::authorize('appointments.manage');
        $data = $request->validate([
            'status' => ['required', Rule::in(StatusPipeline::keys())],
            'reason' => ['nullable', 'string', 'max:60'],
            'recall_interval' => ['nullable', Rule::in(array_column(Settings::get('scheduling.recall_intervals')->array(), 'value'))],
        ]);
        $change->handle($appointment, $data['status'], $data['reason'] ?? null, $data['recall_interval'] ?? null);

        return back();
    }

    /** @return array<int, array<string, mixed>> */
    private function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Appointment::query()->with(['person', 'type', 'practitioner'])
            ->whereBetween('starts_at', [$from, $to])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Appointment $a): array => AppointmentPresenter::row($a))
            ->values()->all();
    }
}
