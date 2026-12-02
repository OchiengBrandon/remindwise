<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Actions\SendBulk;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Rules\ValidAudience;
use App\Domain\Messaging\Support\Audience;
use App\Domain\Messaging\Support\MessageContext;
use App\Domain\Records\Models\Person;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Quick Send and bulk send with a review step (spec 08 §4–5). */
final class SendController extends Controller
{
    public function create(Request $request): Response
    {
        Gate::authorize('messages.send');

        return Inertia::render('messaging/send', [
            'templates' => SmsTemplate::query()->where('is_active', true)->orderBy('name')->get(['key', 'name', 'category', 'language', 'body'])->unique('key')->values()->all(),
            'audiences' => Gate::allows('messages.send_bulk') ? Audience::options() : [],
            'group_names' => Audience::groupNames(),
            'preset_audience' => is_string($request->query('audience')) && Audience::isValid($request->query('audience')) ? $request->query('audience') : null,
            'categories' => array_keys(Settings::get('privacy.consent.defaults')->array()),
            'variables' => collect(Arr::dot(Arr::only(MessageContext::sample(), ['person', 'business', 'reply_keywords'])))
                ->filter(fn (mixed $v, string $k): bool => is_scalar($v) && ! in_array($k, ['business.timezone', 'business.date_format', 'business.time_format'], true))
                ->map(fn (mixed $v, string $k): array => ['path' => $k, 'sample' => (string) $v])->values()->all(),
            'max_segments' => Settings::get('sms.max_segments')->int(),
            'preselected' => Person::query()->whereKey((string) $request->query('person'))->get()
                ->map(fn (Person $p): array => ['id' => $p->id, 'name' => $p->display_name, 'number' => $p->number, 'phone' => $p->phone_primary])->all(),
        ]);
    }

    public function review(Request $request, SendBulk $bulk): JsonResponse
    {
        return response()->json($bulk->review($this->input($request)));
    }

    public function store(Request $request, SendBulk $bulk): RedirectResponse
    {
        $input = $this->input($request);
        $at = $request->input('scheduled_for');
        $result = $bulk->send([...$input, 'scheduled_for' => is_string($at) && $at !== '' ? CarbonImmutable::parse($at) : null]);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count message queued.|:count messages queued.', $result['queued'], ['count' => $result['queued']])]);

        return to_route('outbox.index', ['batch' => $result['batch_id']]);
    }

    /** @return array{audience: string, person_ids: list<string>, numbers: list<string>, category: string, body: string|null, template_key: string|null} */
    private function input(Request $request): array
    {
        Gate::authorize('messages.send');
        $data = $request->validate([
            'audience' => ['required', 'string', 'max:40', new ValidAudience],
            'person_ids' => ['present', 'array', 'max:500'],
            'person_ids.*' => ['string'],
            'numbers' => ['present', 'array', 'max:500'],
            'numbers.*' => ['string', 'max:20'],
            'category' => ['required', Rule::in(array_keys(Settings::get('privacy.consent.defaults')->array()))],
            'body' => ['nullable', 'required_without:template_key', 'string', 'max:1000'],
            'template_key' => ['nullable', 'required_without:body', 'string', 'max:60'],
            'scheduled_for' => ['nullable', 'date', 'after_or_equal:now'],
        ]);
        if ($data['audience'] !== 'selected') {
            Gate::authorize('messages.send_bulk');
        }

        return [
            'audience' => $data['audience'],
            'person_ids' => array_values(array_map(strval(...), $data['person_ids'])),
            'numbers' => array_values(array_filter(array_map(static fn (mixed $n): string => trim((string) $n), $data['numbers']))),
            'category' => $data['category'],
            'body' => $data['body'] ?? null,
            'template_key' => $data['template_key'] ?? null,
        ];
    }
}
