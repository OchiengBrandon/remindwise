<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Http\Controllers;

use App\Domain\Scheduling\Models\AppointmentType;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Appointment types are data (spec 05 §1): name, duration, colour, preparation text, recall interval. */
final class AppointmentTypeController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('settings.manage');

        return Inertia::render('appointments/types', [
            'types' => AppointmentType::query()->orderBy('sort_order')->get()->map(fn (AppointmentType $t): array => [
                ...$t->only(['id', 'key', 'name', 'duration_minutes', 'color', 'recall_interval', 'is_active', 'sort_order']),
                'prep_instructions' => $t->prep_instructions ?? (object) [],
            ])->all(),
            'recall_intervals' => Settings::get('scheduling.recall_intervals')->array(),
            'locales' => array_values(array_filter([Settings::get('localisation.locale')->string(), Settings::get('localisation.secondary_locale')->stringOrNull()])),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        AppointmentType::query()->create([...$data, 'key' => Str::slug($data['name']['en'] ?? reset($data['name']), '_').'_'.Str::lower(Str::random(4))]);

        return back();
    }

    public function update(Request $request, AppointmentType $type): RedirectResponse
    {
        $type->update($this->validated($request));

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        Gate::authorize('settings.manage');

        return $request->validate([
            'name' => ['required', 'array'],
            'name.*' => ['nullable', 'string', 'max:100'],
            'name.en' => ['required', 'string', 'max:100'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'prep_instructions' => ['nullable', 'array'],
            'prep_instructions.*' => ['nullable', 'string', 'max:500'],
            'recall_interval' => ['nullable', Rule::in(array_column(Settings::get('scheduling.recall_intervals')->array(), 'value'))],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ]);
    }
}
