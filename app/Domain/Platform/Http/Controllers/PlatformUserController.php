<?php

declare(strict_types=1);

namespace App\Domain\Platform\Http\Controllers;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Platform\Enums\PlatformRole;
use App\Domain\Platform\Models\PlatformUser;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Platform users (owner only): operators and their platform roles. */
final class PlatformUserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/users/index', [
            'operators' => PlatformUser::query()->orderBy('name')->get()->map(static fn (PlatformUser $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role->value,
                'status' => $u->status->value,
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'is_me' => $u->id === Auth::guard('platform')->id(),
            ])->all(),
            'roles' => array_map(static fn (PlatformRole $r): string => $r->value, PlatformRole::cases()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('platform_users', 'email')],
            'role' => ['required', Rule::enum(PlatformRole::class)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        PlatformUser::query()->create([...$data, 'email' => strtolower($data['email'])]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Platform user created.')]);

        return back();
    }

    public function update(Request $request, PlatformUser $operator): RedirectResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::enum(PlatformRole::class)],
            'status' => ['required', Rule::enum(UserStatus::class)],
        ]);

        if ($operator->id === Auth::guard('platform')->id()) {
            throw ValidationException::withMessages(['role' => __('You cannot change your own role or status.')]);
        }

        $isLastOwner = $operator->role === PlatformRole::Owner
            && PlatformUser::query()->where('role', PlatformRole::Owner->value)->where('status', UserStatus::Active->value)->count() === 1;

        if ($isLastOwner && ($data['role'] !== PlatformRole::Owner->value || $data['status'] !== UserStatus::Active->value)) {
            throw ValidationException::withMessages(['role' => __('Keep at least one active platform owner.')]);
        }

        $operator->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Platform user updated.')]);

        return back();
    }
}
