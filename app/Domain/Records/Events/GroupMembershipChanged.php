<?php

declare(strict_types=1);

namespace App\Domain\Records\Events;

use App\Domain\Records\Models\Group;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** group.member_added / group.member_removed (spec 04 §7); one event per batch change. */
final readonly class GroupMembershipChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<string>  $added  person ids
     * @param  list<string>  $removed  person ids
     */
    public function __construct(public Group $group, public array $added, public array $removed) {}
}
