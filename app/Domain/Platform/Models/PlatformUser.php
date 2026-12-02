<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Platform\Enums\PlatformAbility;
use App\Domain\Platform\Enums\PlatformRole;
use Carbon\CarbonImmutable;
use Database\Factories\PlatformUserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Operator of the Remindwise installation (guard `platform`).
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property PlatformRole $role
 * @property UserStatus $status
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $last_login_ip
 */
#[UseFactory(PlatformUserFactory::class)]
class PlatformUser extends Authenticatable
{
    use Audited;

    /** @use HasFactory<PlatformUserFactory> */
    use HasFactory, HasUlids, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password', 'role', 'status'];

    protected $hidden = ['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'];

    protected $attributes = ['status' => 'active', 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'last_login_at' => null];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => PlatformRole::class,
            'status' => UserStatus::class,
            'two_factor_confirmed_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
        ];
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['last_login_at', 'last_login_ip'];
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function allows(PlatformAbility $ability): bool
    {
        return $this->isActive() && $this->role->can($ability);
    }
}
