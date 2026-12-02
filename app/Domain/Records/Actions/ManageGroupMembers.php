<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Records\Events\GroupMembershipChanged;
use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\GroupMember;
use App\Domain\Records\Models\Person;
use App\Models\User;
use App\Support\Clock\Clock;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Adds and removes people in a static group; keeps the cached count, audits and emits one event. */
final readonly class ManageGroupMembers
{
    public function __construct(private Clock $clock) {}

    /**
     * @param  list<string>  $personIds
     * @return int number of people newly added
     */
    public function add(Group $group, array $personIds, ?User $by, string $source): int
    {
        $this->guard($group);
        // Only people of this workspace (tenant scope) that are not members yet.
        $ids = Person::query()->whereIn('id', array_values(array_unique($personIds)))->pluck('id')->all();
        $existing = $group->members()->where('member_type', Group::MEMBER_PERSON)->whereIn('member_id', $ids)->pluck('member_id')->all();
        $new = array_values(array_diff($ids, $existing));
        if ($new === []) {
            return 0;
        }

        DB::transaction(function () use ($group, $new, $by, $source): void {
            $now = $this->clock->now();
            foreach ($new as $id) {
                GroupMember::query()->create([
                    'group_id' => $group->id,
                    'member_type' => Group::MEMBER_PERSON,
                    'member_id' => (string) $id,
                    'added_by' => $by?->id,
                    'source' => $source,
                    'added_at' => $now,
                ]);
            }
            $this->refreshCount($group);
            Audit::record('group.member_added', 'Added '.count($new).' to group', $group, $by, extra: ['person_ids' => $new, 'source' => $source]);
            event(new GroupMembershipChanged($group, array_values(array_map(strval(...), $new)), []));
        });

        return count($new);
    }

    /**
     * @param  list<string>  $personIds
     * @return int number of people removed
     */
    public function remove(Group $group, array $personIds, ?User $by): int
    {
        $this->guard($group);
        $ids = $group->members()->where('member_type', Group::MEMBER_PERSON)->whereIn('member_id', $personIds)->pluck('member_id')->all();
        if ($ids === []) {
            return 0;
        }

        DB::transaction(function () use ($group, $ids, $by): void {
            $group->members()->where('member_type', Group::MEMBER_PERSON)->whereIn('member_id', $ids)->delete();
            $this->refreshCount($group);
            Audit::record('group.member_removed', 'Removed '.count($ids).' from group', $group, $by, extra: ['person_ids' => $ids]);
            event(new GroupMembershipChanged($group, [], array_values(array_map(strval(...), $ids))));
        });

        return count($ids);
    }

    private function refreshCount(Group $group): void
    {
        $group->forceFill(['member_count_cached' => $group->members()->count()])->saveQuietly();
    }

    private function guard(Group $group): void
    {
        if ($group->isDynamic()) {
            throw new InvalidArgumentException('Dynamic groups have no manual members.');
        }
    }
}
