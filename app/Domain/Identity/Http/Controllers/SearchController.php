<?php

declare(strict_types=1);

namespace App\Domain\Identity\Http\Controllers;

use App\Domain\Identity\Models\Membership;
use App\Domain\Identity\Models\Role;
use App\Domain\Tenancy\Models\Branch;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Command palette search across the workspace (spec 23 §2). Each module contributes a section;
 * people and custom records join when their modules exist.
 */
final class SearchController extends Controller
{
    public const int PER_SECTION = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim($request->string('q')->toString());

        if (mb_strlen($q) < 2) {
            return response()->json(['sections' => []]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $sections = [];

        if (Gate::allows('users.manage')) {
            $sections[] = [
                'key' => 'users',
                'label' => __('Users'),
                'items' => Membership::query()
                    ->whereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->with('user:id,name,email')
                    ->limit(self::PER_SECTION)
                    ->get()
                    ->map(static fn (Membership $m): array => ['id' => $m->id, 'title' => $m->user?->name, 'subtitle' => $m->user?->email, 'url' => route('users.index')])
                    ->all(),
            ];
        }

        if (Gate::allows('roles.manage')) {
            $sections[] = [
                'key' => 'roles',
                'label' => __('Roles'),
                'items' => Role::query()->where('name', 'like', $like)->limit(self::PER_SECTION)->get()
                    ->map(static fn (Role $r): array => ['id' => (string) $r->id, 'title' => $r->name, 'subtitle' => $r->description, 'url' => route('roles.edit', $r)])
                    ->all(),
            ];
        }

        if (Gate::allows('settings.manage')) {
            $sections[] = [
                'key' => 'branches',
                'label' => __('Branches'),
                'items' => Branch::query()->where(fn (Builder $b) => $b->where('name', 'like', $like)->orWhere('code', 'like', $like))->limit(self::PER_SECTION)->get()
                    ->map(static fn (Branch $b): array => ['id' => $b->id, 'title' => $b->name, 'subtitle' => $b->code, 'url' => route('branches.index')])
                    ->all(),
            ];
        }

        return response()->json(['sections' => array_values(array_filter($sections, static fn (array $s): bool => $s['items'] !== []))]);
    }
}
