<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Domain\Tenancy\Models\Tenant;
use App\Models\Contracts\PlatformOwned;
use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit record of a platform operator acting as a tenant user (spec 01 §5). Platform-owned:
 * tenants never see or edit these rows, so it is deliberately not tenant-scoped.
 *
 * @property string $id
 * @property string $platform_user_id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $reason
 * @property string|null $ip_address
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $ended_reason
 */
class Impersonation extends Model implements PlatformOwned
{
    public const string ENDED_STOPPED = 'stopped';

    public const string ENDED_EXPIRED = 'expired';

    public const string ENDED_INVALID = 'invalid';

    protected $fillable = ['platform_user_id', 'tenant_id', 'user_id', 'reason', 'ip_address', 'started_at', 'expires_at'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<PlatformUser, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(PlatformUser::class, 'platform_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }

    public function end(string $reason): void
    {
        if ($this->ended_at === null) {
            $this->forceFill(['ended_at' => now(), 'ended_reason' => $reason])->save();
        }
    }
}
