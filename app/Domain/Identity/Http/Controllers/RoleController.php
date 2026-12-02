<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Actions\CloneRole;
use App\Domain\Identity\Actions\SaveRole;
use App\Domain\Identity\Http\Requests\RoleMatrixRequest;
use App\Domain\Identity\Http\Requests\RoleRequest;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Permissions\PermissionCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Tenant roles and the permission matrix (spec 01 §6 "Roles"). */
final class RoleController extends Controller
{
    public function index(PermissionCatalog $catalog): Response
    {
        Gate::authorize('viewAny', Role::class);

        $roles = Role::query()->with('permissions:id,name')->withCount('users')->orderBy('name')->get();

        return Inertia::render('roles/index', [
            'roles' => $roles->map(static fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'is_locked' => $role->is_locked,
                'users_count' => (int) $role->getAttribute('users_count'),
                'permissions' => $role->permissions->pluck('name')->values()->all(),
            ])->all(),
            'groups' => $catalog->grouped(app()->getLocale()),
        ]);
    }

    public function create(PermissionCatalog $catalog): Response
    {
        Gate::authorize('create', Role::class);

        return Inertia::render('roles/edit', ['role' => null, 'groups' => $catalog->grouped(app()->getLocale())]);
    }

    public function store(RoleRequest $request, SaveRole $save): RedirectResponse
    {
        $save->handle(null, $this->payload($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role created.')]);

        return to_route('roles.index');
    }

    public function edit(Role $role, PermissionCatalog $catalog): Response
    {
        Gate::authorize('viewAny', Role::class);

        return Inertia::render('roles/edit', [
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'description' => $role->description,
                'is_locked' => $role->is_locked,
                'permissions' => $role->permissions()->pluck('name')->values()->all(),
            ],
            'groups' => $catalog->grouped(app()->getLocale()),
        ]);
    }

    public function update(RoleRequest $request, Role $role, SaveRole $save): RedirectResponse
    {
        $save->handle($role, $this->payload($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated.')]);

        return to_route('roles.index');
    }

    public function matrix(RoleMatrixRequest $request): RedirectResponse
    {
        /** @var array<string, list<string>> $matrix */
        $matrix = $request->validated('roles');
        $roles = Role::query()->with('permissions:id,name')->whereKey(array_keys($matrix))->get();

        abort_if($roles->count() !== count($matrix), 404);
        abort_if($roles->contains(fn (Role $role): bool => $role->is_locked), 403, __('Locked roles cannot be changed.'));

        DB::transaction(function () use ($roles, $matrix): void {
            foreach ($roles as $role) {
                $before = $role->permissions->pluck('name')->sort()->values()->all();
                $after = collect($matrix[(string) $role->getKey()])->sort()->values()->all();
                $role->syncPermissions($after);

                if ($before !== $after) {
                    Audit::record('permissions_changed', 'Role permissions changed', $role, auth()->user(), ['permissions' => $before], ['permissions' => $after]);
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permissions saved.')]);

        return to_route('roles.index');
    }

    public function duplicate(Role $role, CloneRole $clone): RedirectResponse
    {
        Gate::authorize('create', Role::class);

        $copy = $clone->handle($role, __('(copy)'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role duplicated.')]);

        return to_route('roles.edit', $copy);
    }

    public function destroy(Role $role): RedirectResponse
    {
        Gate::authorize('delete', $role);

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => __('Remove this role from all users before deleting it.')]);
        }

        $role->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role deleted.')]);

        return to_route('roles.index');
    }

    /** @return array{name: string, description: string|null, permissions: list<string>} */
    private function payload(RoleRequest $request): array
    {
        /** @var list<string> $permissions */
        $permissions = array_values($request->validated('permissions'));
        $description = $request->validated('description');

        return [
            'name' => $request->string('name')->trim()->toString(),
            'description' => is_string($description) ? $description : null,
            'permissions' => $permissions,
        ];
    }
}
