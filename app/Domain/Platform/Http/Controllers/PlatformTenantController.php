<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Platform\Actions\ChangeTenantStatus;
use App\Domain\Platform\Actions\CreateTenant;
use App\Domain\Platform\Http\Requests\CreateTenantRequest;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Platform → Tenants: list, create, lifecycle, plan, usage (spec 01 §6). */
final class PlatformTenantController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TenantStatus::class)],
        ]);

        $tenants = Tenant::query()
            ->with('plan:id,key,name')
            ->withCount(['memberships', 'branches'])
            ->when($filters['search'] ?? null, fn ($q, string $search) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('slug', 'like', "%{$search}%")))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $locale = app()->getLocale();

        return Inertia::render('platform/tenants/index', [
            'tenants' => $tenants->through(fn (Tenant $t): array => [
                'id' => $t->id,
                'name' => $t->name,
                'slug' => $t->slug,
                'status' => $t->status->value,
                'business_type_key' => $t->business_type_key,
                'plan' => $t->plan?->label($locale),
                'plan_id' => $t->plan_id,
                'members_count' => (int) $t->getAttribute('memberships_count'),
                'branches_count' => (int) $t->getAttribute('branches_count'),
                'trial_ends_at' => $t->trial_ends_at?->toIso8601String(),
                'suspension_reason' => $t->suspension_reason,
                'created_at' => $t->created_at?->toIso8601String(),
            ]),
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $filters['status'] ?? ''],
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get()->map(fn (Plan $p): array => ['id' => $p->id, 'name' => $p->label($locale)])->all(),
            'statuses' => array_map(static fn (TenantStatus $s): string => $s->value, TenantStatus::cases()),
            'timezones' => DateTimeZone::listIdentifiers(),
            'defaults' => [
                'business_type_key' => config()->string('remindwise.platform.default_business_type'),
                'timezone' => config()->string('remindwise.platform.default_timezone'),
            ],
        ]);
    }

    public function store(CreateTenantRequest $request, CreateTenant $create): RedirectResponse
    {
        $operator = Auth::guard('platform')->user();
        abort_unless($operator instanceof PlatformUser, 401);

        /** @var array{name: string, slug: string, business_type_key: string, timezone: string, plan_id: string|null, trial_days: int|null, owner_email: string} $data */
        $data = array_merge(['plan_id' => null, 'trial_days' => null], $request->validated());
        $create->handle($data, $operator);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace created and owner invited.')]);

        return to_route('platform.tenants.index');
    }

    public function status(Request $request, Tenant $tenant, ChangeTenantStatus $change): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TenantStatus::class)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $change->handle($tenant, TenantStatus::from($data['status']), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Workspace status updated.')]);

        return back();
    }

    public function plan(Request $request, Tenant $tenant): RedirectResponse
    {
        $data = $request->validate(['plan_id' => ['nullable', 'string', Rule::exists('plans', 'id')]]);
        $tenant->update(['plan_id' => $data['plan_id'] ?? null]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Plan updated.')]);

        return back();
    }
}
