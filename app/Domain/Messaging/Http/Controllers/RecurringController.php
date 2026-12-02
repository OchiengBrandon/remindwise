<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Models\RecurringSchedule;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Rules\ValidAudience;
use App\Domain\Messaging\Support\Audience;
use App\Domain\Messaging\Support\RecurringRunner;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Clock\Clock;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use RRule\RRule;
use Throwable;

/** Recurring schedules screen (spec 09): RRULE, local send time, audience, template. */
final class RecurringController extends Controller
{
    public function index(RecurringRunner $runner, Clock $clock): Response
    {
        Gate::authorize('recurring.manage');

        return Inertia::render('messaging/recurring', [
            'schedules' => RecurringSchedule::query()->orderBy('name')->get()->map(fn (RecurringSchedule $s): array => [
                ...$s->only(['id', 'name', 'rrule', 'send_time', 'audience', 'template_key', 'category', 'is_active']),
                'next_run_at' => $s->next_run_at?->toIso8601String(),
                'last_run_at' => $s->last_run_at?->toIso8601String(),
            ])->all(),
            'audiences' => Audience::options(),
            'group_names' => Audience::groupNames(),
            'templates' => SmsTemplate::query()->orderBy('name')->get(['key', 'name', 'category'])->unique('key')->values()->all(),
            'categories' => array_keys(Settings::get('privacy.consent.defaults')->array()),
            'preview_limit' => Settings::get('recurring.max_occurrences_preview')->int(),
            'default_send_time' => Settings::get('recurring.default_send_time')->time()->format(),
        ]);
    }

    public function preview(Request $request, RecurringRunner $runner, Clock $clock): JsonResponse
    {
        Gate::authorize('recurring.manage');
        $data = $request->validate(['rrule' => ['required', 'string', 'max:255'], 'send_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/']]);

        return response()->json(array_map(static fn (CarbonImmutable $d): string => $d->toIso8601String(), $runner->occurrences($data['rrule'], $data['send_time'], $clock->now(), 5)));
    }

    public function store(Request $request, RecurringRunner $runner): RedirectResponse
    {
        $runner->schedule(new RecurringSchedule($this->validated($request)));

        return back();
    }

    public function update(Request $request, RecurringSchedule $schedule, RecurringRunner $runner): RedirectResponse
    {
        $runner->schedule($schedule->fill($this->validated($request)));

        return back();
    }

    public function destroy(RecurringSchedule $schedule): RedirectResponse
    {
        Gate::authorize('recurring.manage');
        $schedule->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        Gate::authorize('recurring.manage');

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'rrule' => ['required', 'string', 'max:255', static function (string $a, mixed $v, Closure $fail): void {
                try {
                    new RRule((string) $v);
                } catch (Throwable) {
                    $fail(__('Enter a valid recurrence rule (RRULE).'));
                }
            }],
            'send_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'audience' => ['required', 'string', 'max:40', new ValidAudience],
            'template_key' => ['required', Rule::exists('sms_templates', 'key')->where('tenant_id', resolve(CurrentTenant::class)->id())],
            'category' => ['required', Rule::in(array_keys(Settings::get('privacy.consent.defaults')->array()))],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
