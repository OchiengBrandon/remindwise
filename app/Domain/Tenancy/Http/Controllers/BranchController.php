<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Http\Controllers;

use App\Domain\Tenancy\Http\Requests\BranchRequest;
use App\Domain\Tenancy\Models\Branch;
use App\Http\Controllers\Controller;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Branches CRUD with default branch and map location (spec 01 §6). */
final class BranchController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('settings.manage');

        return Inertia::render('branches/index', [
            'branches' => Branch::query()->orderByDesc('is_default')->orderBy('name')->get()->map(static fn (Branch $b): array => [
                ...$b->only(['id', 'code', 'name', 'phone', 'email', 'address_line', 'town', 'county', 'map_url', 'timezone', 'is_default', 'is_active']),
                'latitude' => $b->latitude === null ? null : (float) $b->latitude,
                'longitude' => $b->longitude === null ? null : (float) $b->longitude,
                'map_link' => $b->mapLink(),
            ])->all(),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function store(BranchRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_default'] = $data['is_default'] || ! Branch::query()->exists();
        Branch::query()->create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Branch created.')]);

        return to_route('branches.index');
    }

    public function update(BranchRequest $request, Branch $branch): RedirectResponse
    {
        $data = $request->validated();

        if ($branch->is_default && ! $data['is_default']) {
            throw ValidationException::withMessages(['is_default' => __('Choose another default branch instead of unsetting this one.')]);
        }

        if ($branch->is_default && ! $data['is_active']) {
            throw ValidationException::withMessages(['is_active' => __('The default branch must stay active.')]);
        }

        $branch->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Branch updated.')]);

        return to_route('branches.index');
    }

    public function destroy(Branch $branch): RedirectResponse
    {
        Gate::authorize('settings.manage');

        if ($branch->is_default) {
            throw ValidationException::withMessages(['branch' => __('The default branch cannot be deleted.')]);
        }

        $branch->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Branch deleted.')]);

        return to_route('branches.index');
    }
}
