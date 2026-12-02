<?php

declare(strict_types=1);

namespace App\Domain\Records\Http\Controllers;

use App\Domain\Messaging\Support\Audience;
use App\Domain\Records\Actions\ManageGroupMembers;
use App\Domain\Records\Actions\SaveGroup;
use App\Domain\Records\Http\Requests\GroupRequest;
use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\Person;
use App\Domain\Records\Support\PersonPresenter;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Facades\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Groups screen (spec 04 §3, §6): list, members, add/remove, archive. */
final class GroupController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('records.view');
        $archived = $request->boolean('archived');

        return Inertia::render('groups/index', [
            'groups' => Group::query()->where('is_archived', $archived)->orderBy('name')->get()
                ->map(fn (Group $g): array => [
                    ...$g->only(['id', 'name', 'description', 'type', 'rule', 'color', 'is_archived']),
                    'members' => $g->isDynamic() ? $g->liveCount() : $g->member_count_cached,
                ])->all(),
            'rules' => Audience::ruleKeys(),
            'palette' => $this->palette(),
            'archived' => $archived,
        ]);
    }

    public function store(GroupRequest $request, SaveGroup $save): RedirectResponse
    {
        $group = $save->handle($request->validated(), null, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Group created.')]);

        return to_route('groups.show', ['group' => $group->id]);
    }

    public function show(Request $request, Group $group): Response
    {
        Gate::authorize('records.view');
        $q = $request->string('q')->trim()->toString();
        $members = PersonController::search($group->isDynamic() ? $group->audience() : Person::query()->whereIn('id', $group->members()->where('member_type', Group::MEMBER_PERSON)->select('member_id')), $q !== '' ? $q : null)
            ->orderBy('display_name')->paginate(25)->withQueryString()->through(PersonPresenter::row(...));

        return Inertia::render('groups/show', [
            'group' => [
                ...$group->only(['id', 'name', 'description', 'type', 'rule', 'color', 'is_archived']),
                'members' => $members->total(),
            ],
            'members' => $members,
            'rules' => Audience::ruleKeys(),
            'palette' => $this->palette(),
            'filters' => ['q' => $q],
        ]);
    }

    public function update(GroupRequest $request, Group $group, SaveGroup $save): RedirectResponse
    {
        $save->handle($request->validated(), $group, $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Saved.')]);

        return back();
    }

    public function destroy(Group $group): RedirectResponse
    {
        Gate::authorize('records.delete');
        $group->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Group deleted.')]);

        return to_route('groups.index');
    }

    public function addMembers(Request $request, Group $group, ManageGroupMembers $members): RedirectResponse
    {
        $ids = $this->memberIds($request, $group);
        $added = $members->add($group, $ids, $this->user($request), $request->string('source')->toString() === 'bulk' ? 'bulk' : 'manual');
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count person added.|:count people added.', $added, ['count' => $added])]);

        return back();
    }

    public function removeMembers(Request $request, Group $group, ManageGroupMembers $members): RedirectResponse
    {
        $removed = $members->remove($group, $this->memberIds($request, $group), $this->user($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice(':count person removed.|:count people removed.', $removed, ['count' => $removed])]);

        return back();
    }

    /** @return list<string> */
    private function memberIds(Request $request, Group $group): array
    {
        Gate::authorize('records.edit');
        abort_if($group->isDynamic(), 422, __('Members of a dynamic group follow its rule.'));
        $data = $request->validate(['person_ids' => ['required', 'array', 'min:1', 'max:500'], 'person_ids.*' => ['string', 'max:26']]);

        return array_values(array_map(strval(...), $data['person_ids']));
    }

    /** @return list<string> */
    private function palette(): array
    {
        return array_values(array_filter([
            Settings::get('branding.primary_color')->stringOrNull(),
            Settings::get('branding.accent_color')->stringOrNull(),
        ]));
    }

    private function user(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
    }
}
