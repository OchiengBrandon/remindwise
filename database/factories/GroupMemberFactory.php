<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\GroupMember;
use App\Domain\Records\Models\Person;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GroupMember>
 */
class GroupMemberFactory extends Factory
{
    use ResolvesTenant;

    protected $model = GroupMember::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'group_id' => Group::factory(),
            'member_type' => Group::MEMBER_PERSON,
            'member_id' => Person::factory(),
            'added_by' => null,
            'source' => 'manual',
            'added_at' => now(),
        ];
    }
}
