<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Audit\Support\Audit;
use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Http\Requests\UpdateMemberRequest;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Branch;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Workspace users: members, pending invitations, roles and branch access (spec 01 §6). */
final class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('users.manage');

        $members = Membership::query()
            ->with(['user' => fn ($q) => $q->with('roles:id,name')])
            ->orderByDesc('is_owner')->oldest()
            ->get();

        return Inertia::render('users/index', [
            'members' => $members->filter(static fn (Membership $m): bool => $m->user !== null)->map(static fn (Membership $m): array => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'title' => $m->title,
                'is_owner' => $m->is_owner,
                'status' => $m->status->value,
                'roles' => $m->user?->roles->pluck('name')->values()->all() ?? [],
                'branch_ids' => $m->branch_ids,
                'last_active_at' => $m->last_active_at?->toIso8601String(),
                'two_factor' => $m->user?->two_factor_confirmed_at !== null,
                'is_me' => $m->user_id === $request->user()?->getKey(),
            ])->values()->all(),
            'invitations' => Invitation::query()->pending()->latest()->get()->map(static fn (Invitation $i): array => [
                'id' => $i->id,
                'email' => $i->email,
                'roles' => $i->role_names,
                'branch_ids' => $i->branch_ids,
                'state' => $i->state(),
                'expires_at' => $i->expires_at->toIso8601String(),
                'send_count' => $i->send_count,
            ])->all(),
            'roles' => Role::query()->orderBy('name')->pluck('name')->all(),
            'branches' => Branch::query()->active()->orderBy('name')->get(['id', 'name', 'code'])->toArray(),
        ]);
    }

    public function update(UpdateMemberRequest $request, Membership $membership): RedirectResponse
    {
        $user = $membership->user()->firstOrFail();

        DB::transaction(function () use ($request, $membership, $user): void {
            /** @var list<string> $branchIds */
            $branchIds = $request->boolean('all_branches') ? [] : array_values($request->validated('branch_ids', []));
            $membership->update([
                'title' => $request->validated('title'),
                'branch_ids' => $request->boolean('all_branches') ? null : $branchIds,
            ]);
            $before = $user->roles()->pluck('name')->sort()->values()->all();
            $user->syncRoles(Role::query()->whereIn('name', $request->validated('roles'))->get());
            $after = $user->roles()->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                Audit::record('roles_changed', 'User roles changed', $membership, $request->user(), ['roles' => $before], ['roles' => $after], ['user_id' => $user->getKey()]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('User updated.')]);

        return back();
    }

    public function disable(Request $request, Membership $membership): RedirectResponse
    {
        Gate::authorize('users.manage');
        $this->guardSelfAndOwner($request, $membership);

        $membership->update(['status' => MembershipStatus::Disabled]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('User disabled.')]);

        return back();
    }

    public function enable(Membership $membership): RedirectResponse
    {
        Gate::authorize('users.manage');

        $membership->update(['status' => MembershipStatus::Active]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('User enabled.')]);

        return back();
    }

    private function guardSelfAndOwner(Request $request, Membership $membership): void
    {
        $actor = $request->user();

        if ($actor instanceof User && $membership->user_id === $actor->getKey()) {
            throw ValidationException::withMessages(['membership' => __('You cannot disable your own access.')]);
        }

        if ($membership->is_owner) {
            throw ValidationException::withMessages(['membership' => __('The workspace owner cannot be disabled.')]);
        }
    }
}
