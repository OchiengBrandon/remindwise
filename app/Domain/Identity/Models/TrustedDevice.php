<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A browser the user chose to trust after confirming an SMS sign-in code. The cookie holds a random
 * token; only its SHA-256 is stored, so a database leak cannot be replayed. Revocable and bound to
 * the browser's user agent.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token_hash
 * @property string $user_agent_hash
 * @property string $label
 * @property string|null $ip_address
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 */
class TrustedDevice extends Model
{
    use MassPrunable;

    protected $fillable = ['user_id', 'token_hash', 'user_agent_hash', 'label', 'ip_address', 'last_used_at', 'expires_at', 'revoked_at'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where(fn (Builder $q): Builder => $q->where('expires_at', '<', now())->orWhereNotNull('revoked_at'));
    }
}
