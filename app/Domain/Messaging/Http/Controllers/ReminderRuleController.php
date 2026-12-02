<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\ReminderRule;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Support\ReminderPlanner;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Reminders screen: the rules that schedule appointment, order, recall and birthday messages. */
final class ReminderRuleController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('workflows.view');
        $pending = Message::query()->where('source_type', ReminderPlanner::SOURCE)->whereIn('status', ['scheduled', 'queued'])
            ->selectRaw('source_id, count(*) as total')->groupBy('source_id')->pluck('total', 'source_id');
        $sent = Message::query()->where('source_type', ReminderPlanner::SOURCE)->where('created_at', '>=', now()->subDays(30))->whereIn('status', ['submitted', 'sent', 'delivered'])
            ->selectRaw('source_id, count(*) as total')->groupBy('source_id')->pluck('total', 'source_id');

        return Inertia::render('messaging/reminders', [
            'rules' => ReminderRule::query()->orderBy('sort_order')->get()->map(fn (ReminderRule $r): array => [
                ...$r->only(['id', 'name', 'trigger', 'offset_minutes', 'send_time', 'template_key', 'category', 'is_active', 'sort_order']),
                'pending' => (int) ($pending[$r->id] ?? 0),
                'sent_30d' => (int) ($sent[$r->id] ?? 0),
            ])->all(),
            'triggers' => ReminderPlanner::triggers(),
            'templates' => SmsTemplate::query()->orderBy('name')->get(['key', 'name', 'category'])->unique('key')->values()->all(),
            'categories' => array_keys(Settings::get('privacy.consent.defaults')->array()),
            'can_edit' => Gate::allows('workflows.edit'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ReminderRule::query()->create($this->validated($request));

        return back();
    }

    public function update(Request $request, ReminderRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));

        return back();
    }

    public function destroy(ReminderRule $rule): RedirectResponse
    {
        Gate::authorize('workflows.edit');
        $rule->delete();

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        Gate::authorize('workflows.edit');

        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger' => ['required', Rule::in(ReminderPlanner::triggers())],
            'offset_minutes' => ['required', 'integer', 'between:-525600,525600'],
            'send_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'template_key' => ['required', Rule::exists('sms_templates', 'key')->where('tenant_id', resolve(CurrentTenant::class)->id())],
            'category' => ['required', Rule::in(array_keys(Settings::get('privacy.consent.defaults')->array()))],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ]);
    }
}
