<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\MembershipFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's membership in a tenant (`tenant_user`, spec 01 §3). Roles live in spatie tables;
 * branch restriction lives here (`branch_ids = null` means every branch).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property bool $is_owner
 * @property string|null $title
 * @property list<string>|null $branch_ids
 * @property MembershipStatus $status
 * @property string|null $invited_by
 * @property CarbonImmutable|null $invited_at
 * @property CarbonImmutable|null $joined_at
 * @property CarbonImmutable|null $last_active_at
 * @property array<string, mixed>|null $preferences
 */
#[UseFactory(MembershipFactory::class)]
class Membership extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<MembershipFactory> */
    use HasFactory;

    protected $table = 'tenant_user';

    protected $fillable = [
        'tenant_id', 'user_id', 'is_owner', 'title', 'branch_ids', 'status',
        'invited_by', 'invited_at', 'joined_at', 'last_active_at', 'preferences',
    ];

    protected function casts(): array
    {
        return [
            'is_owner' => 'boolean',
            'branch_ids' => 'array',
            'status' => MembershipStatus::class,
            'invited_at' => 'immutable_datetime',
            'joined_at' => 'immutable_datetime',
            'last_active_at' => 'immutable_datetime',
            'preferences' => 'array',
        ];
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['last_active_at'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param Builder<Membership> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->where('status', MembershipStatus::Active->value);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function hasAllBranches(): bool
    {
        return $this->branch_ids === null;
    }

    public function canAccessBranch(?string $branchId): bool
    {
        if ($this->branch_ids === null || $branchId === null) {
            return true;
        }

        return in_array($branchId, $this->branch_ids, true);
    }
}
