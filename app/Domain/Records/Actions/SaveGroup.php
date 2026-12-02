<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Domain\Records\Models\Group;
use App\Models\User;

/** Creates or updates a group (spec 04 §3); dynamic groups cache their evaluated count. */
final class SaveGroup
{
    /** @param array<string, mixed> $data validated GroupRequest input */
    public function handle(array $data, ?Group $group, ?User $by): Group
    {
        if (! $group instanceof Group) {
            $group = new Group([
                'type' => $data['type'],
                'entity_scope' => Group::MEMBER_PERSON,
                'created_by' => $by?->id,
            ]);
        }

        $group->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'rule' => $group->isDynamic() ? $data['rule'] : null,
            'color' => $data['color'] ?? null,
            'is_archived' => (bool) ($data['is_archived'] ?? $group->is_archived),
        ]);
        $group->save();

        if ($group->isDynamic()) {
            $group->forceFill(['member_count_cached' => $group->liveCount()])->saveQuietly();
        }

        return $group;
    }
}
