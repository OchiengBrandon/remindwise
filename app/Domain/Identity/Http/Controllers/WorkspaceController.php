<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Actions\SwitchTenant;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tenant chooser: post-login landing, remembers the last workspace (spec 01 §5). */
final class WorkspaceController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->authUser($request);
        $tenants = $user->accessibleTenants();

        if (! $request->boolean('choose')) {
            $last = $tenants->firstWhere('id', $user->last_tenant_id);
            $target = $last ?? ($tenants->count() === 1 ? $tenants->first() : null);

            if ($target instanceof Tenant) {
                return to_route('dashboard', ['tenant' => $target->slug]);
            }
        }

        return Inertia::render('workspaces/index', [
            'workspaces' => $tenants->map(static fn (Tenant $tenant): array => [
                'id' => $tenant->id,
                'slug' => $tenant->slug,
                'name' => $tenant->name,
                'status' => $tenant->status->value,
                'is_last' => $tenant->id === $user->last_tenant_id,
            ])->all(),
        ]);
    }

    public function switch(Request $request, string $slug, SwitchTenant $switch): RedirectResponse
    {
        $tenant = Tenant::query()->where('slug', $slug)->firstOrFail();
        $switch->handle($this->authUser($request), $tenant);

        return to_route('dashboard', ['tenant' => $tenant->slug]);
    }
}
