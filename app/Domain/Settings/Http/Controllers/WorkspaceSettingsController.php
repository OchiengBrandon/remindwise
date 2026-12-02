<?php

declare(strict_types=1);

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\CurrentMembership;
use App\Domain\Settings\Actions\SaveSettings;
use App\Domain\Settings\Models\SettingDefinition;
use App\Domain\Settings\Services\SettingsService;
use App\Domain\Settings\Support\Scope;
use App\Domain\Settings\Support\SettingsPresenter;
use App\Domain\Tenancy\Models\Branch;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Workspace settings (spec 02 §5): scope switcher Tenant / Branch / Personal. Tenant and branch
 * scopes need each definition's permission (default `settings.manage`); the personal scope is
 * open to every member for settings that allow it.
 */
final class WorkspaceSettingsController extends Controller
{
    public function index(Request $request, SettingsPresenter $presenter, SettingsService $settings, CurrentTenant $tenant): Response
    {
        [$scope, $scopeParam, $branch] = $this->scope($request);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $context = $settings->for($tenant->require(), $branch, $scopeParam === 'user' ? $user : null);
        $rows = $presenter->rows($scope, $context, $this->visibility($scopeParam), SettingsPresenter::activeFeatures($tenant->get()));
        abort_if($rows === [] && $scopeParam !== 'user', 403);

        return Inertia::render('workspace-settings/index', [
            'rows' => $rows,
            'scope' => $scopeParam,
            'scopes' => [
                'can_manage' => Gate::allows('settings.manage'),
                'branches' => Gate::allows('settings.manage') ? Branch::query()->active()->orderBy('name')->get(['id', 'name'])
                    ->filter(fn (Branch $b): bool => resolve(CurrentMembership::class)->canAccessBranch($b->id))->values()->all() : [],
            ],
            'roles' => Role::query()->orderBy('name')->pluck('name')->all(),
        ]);
    }

    public function update(Request $request, SaveSettings $save): RedirectResponse
    {
        $data = $request->validate([
            'scope' => ['required', 'string', 'max:40'],
            'values' => ['present', 'array'],
            'reset' => ['present', 'array'],
            'reset.*' => ['string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        [$scope, $scopeParam] = $this->scope($request, $data['scope']);

        $count = $save->handle($scope, $data['values'], array_values($data['reset']), $this->visibility($scopeParam), $data['reason'] ?? null);
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count setting saved.|:count settings saved.', $count, ['count' => $count])]);

        return to_route('workspace-settings.index', ['scope' => $scopeParam]);
    }

    /**
     * @return array{0: Scope, 1: string, 2: Branch|null}
     */
    private function scope(Request $request, ?string $param = null): array
    {
        $param ??= (string) $request->query('scope', Gate::allows('settings.manage') ? 'tenant' : 'user');
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($param === 'user') {
            return [Scope::user($user), 'user', null];
        }

        abort_unless(Gate::allows('settings.manage'), 403);

        if (str_starts_with($param, 'branch:')) {
            $branch = Branch::query()->findOrFail(substr($param, 7));
            abort_unless(resolve(CurrentMembership::class)->canAccessBranch($branch->id), 403);

            return [Scope::branch($branch), $param, $branch];
        }

        abort_unless($param === 'tenant', 404);

        return [Scope::tenant(resolve(CurrentTenant::class)->require()), 'tenant', null];
    }

    /** @return Closure(SettingDefinition): bool */
    private function visibility(string $scopeParam): Closure
    {
        return $scopeParam === 'user'
            ? static fn (): bool => true
            : static fn (SettingDefinition $d): bool => Gate::allows($d->requires_permission);
    }
}
