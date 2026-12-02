<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invitation to join a tenant with roles and branch access (spec 01 §3 user_invitations).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $email
 * @property list<string> $role_names
 * @property list<string>|null $branch_ids
 * @property string|null $title
 * @property bool $is_owner
 * @property string $token_hash
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $revoked_at
 * @property int $send_count
 * @property CarbonImmutable|null $last_sent_at
 * @property string|null $invited_by
 * @property string|null $accepted_user_id
 */
#[UseFactory(InvitationFactory::class)]
class Invitation extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    protected $table = 'user_invitations';

    protected $fillable = [
        'tenant_id', 'email', 'role_names', 'branch_ids', 'title', 'is_owner', 'token_hash', 'expires_at',
        'invited_by', 'send_count', 'last_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'role_names' => 'array',
            'is_owner' => 'boolean',
            'branch_ids' => 'array',
            'expires_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_sent_at' => 'immutable_datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /** @param Builder<Invitation> $query */
    protected function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->isPending() && ! $this->isExpired();
    }

    /** pending | expired | accepted | revoked */
    public function state(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->isExpired() => 'expired',
            default => 'pending',
        };
    }
}
