<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\GroupMemberFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $group_id
 * @property string $member_type
 * @property string $member_id
 * @property string|null $added_by
 * @property string $source
 * @property CarbonImmutable $added_at
 */
#[UseFactory(GroupMemberFactory::class)]
class GroupMember extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<GroupMemberFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['group_id', 'member_type', 'member_id', 'added_by', 'source', 'added_at'];

    protected function casts(): array
    {
        return ['added_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
