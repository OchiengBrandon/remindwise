<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Messaging\Support\MessageContext;
use App\Domain\Messaging\Support\SegmentCalculator;
use App\Domain\Messaging\Support\TemplateRenderer;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** SMS template library (spec 08 §2): one row per key and language, versioned on edit. */
final class TemplateController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('templates.manage');

        return Inertia::render('messaging/templates', [
            'templates' => SmsTemplate::query()->orderBy('name')->orderBy('language')->get()
                ->map(fn (SmsTemplate $t): array => $t->only(['id', 'key', 'language', 'name', 'category', 'body', 'is_active', 'version']))->all(),
            'languages' => array_values(array_filter([Settings::get('localisation.locale')->string(), Settings::get('localisation.secondary_locale')->stringOrNull()])),
            'categories' => array_keys(Settings::get('privacy.consent.defaults')->array()),
            'variables' => self::variables(MessageContext::sample()),
            'max_segments' => Settings::get('sms.max_segments')->int(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        SmsTemplate::query()->create($this->validated($request) + ['version' => 1]);

        return back();
    }

    public function update(Request $request, SmsTemplate $template): RedirectResponse
    {
        $data = $this->validated($request, $template);
        $template->fill($data);
        if ($template->isDirty('body')) {
            $template->version++;
        }
        $template->save();

        return back();
    }

    public function destroy(SmsTemplate $template): RedirectResponse
    {
        Gate::authorize('templates.manage');
        $template->delete();

        return back();
    }

    /** Renders a body with sample data and reports segments and unknown variables. */
    public function preview(Request $request): JsonResponse
    {
        Gate::authorize('templates.manage');
        $body = (string) $request->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        $sample = MessageContext::sample();
        $rendered = TemplateRenderer::render($body, $sample);

        return response()->json(['rendered' => $rendered, 'segments' => SegmentCalculator::analyse($rendered), 'unknown' => TemplateRenderer::unknown($body, $sample)]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SmsTemplate $template = null): array
    {
        Gate::authorize('templates.manage');

        return $request->validate([
            'key' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_.]+$/', Rule::unique('sms_templates')->where('tenant_id', resolve(CurrentTenant::class)->id())->where('language', $request->input('language'))->ignore($template?->id)],
            'language' => ['required', 'string', 'max:5'],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Settings::get('privacy.consent.defaults')->array()))],
            'body' => ['required', 'string', 'max:2000'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    /**
     * Dotted variable paths with sample values for the picker.
     *
     * @param  array<string, mixed>  $sample
     * @return list<array{path: string, sample: string}>
     */
    private static function variables(array $sample): array
    {
        $out = [];
        foreach (Arr::dot(Arr::except($sample, ['locale'])) as $path => $value) {
            if (is_scalar($value) && ! str_starts_with((string) $path, 'business.') || in_array($path, ['business.name', 'business.phone', 'business.website', 'business.address'], true)) {
                $out[] = ['path' => (string) $path, 'sample' => (string) $value];
            }
        }

        return $out;
    }
}
