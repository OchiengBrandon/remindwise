<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Http\Requests\PlanRequest;
use App\Domain\Platform\Models\Plan;
use App\Domain\Settings\Data\ResolvedSetting;
use App\Domain\Settings\Features\SettingsFeatureDriver;
use App\Domain\Settings\Models\SettingDefinition;
use App\Http\Controllers\Controller;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/plans/index', [
            'plans' => Plan::query()->withCount('tenants')->orderBy('sort_order')->get()->map(static fn (Plan $p): array => [
                ...$p->only(['id', 'key', 'name', 'description', 'limits', 'price_minor', 'currency', 'billing_period', 'is_public', 'is_active', 'sort_order']),
                'tenants_count' => (int) $p->getAttribute('tenants_count'),
            ])->all(),
            'default_currency' => config()->string('remindwise.platform.default_currency'),
            // Features a plan can switch off: every `features.*` setting definition.
            'feature_catalog' => collect(Settings::platform()->all(static fn (SettingDefinition $d): bool => str_starts_with($d->key, SettingsFeatureDriver::PREFIX)))
                ->map(static fn (ResolvedSetting $s): array => ['key' => substr($s->definition->key, strlen(SettingsFeatureDriver::PREFIX)), 'label' => $s->definition->labelFor(app()->getLocale())])
                ->values()->all(),
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        Plan::query()->create($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan created.')]);

        return to_route('platform.plans.index');
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        $plan->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan updated.')]);

        return to_route('platform.plans.index');
    }

    public function destroy(Plan $plan): RedirectResponse
    {
        if ($plan->tenants()->exists()) {
            throw ValidationException::withMessages(['plan' => __('Move workspaces to another plan before deleting this one.')]);
        }

        $plan->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan deleted.')]);

        return to_route('platform.plans.index');
    }
}
