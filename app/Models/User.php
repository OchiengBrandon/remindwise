<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Identity\Enums\MembershipStatus;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * A person who signs in. May belong to several tenants with different roles (spec 01 §2).
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property string|null $locale
 * @property string|null $avatar_path
 * @property UserStatus $status
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $last_login_ip
 * @property string|null $last_tenant_id
 * @property array<string, mixed>|null $preferences
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'locale', 'avatar_path', 'preferences'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    use Audited;

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, HasUlids, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /** Defaults so freshly created models expose every column (strict mode). */
    protected $attributes = [
        'status' => 'active',
        'last_tenant_id' => null,
        'locale' => null,
        'preferences' => null,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'status' => UserStatus::class,
            'last_login_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'preferences' => 'array',
        ];
    }

    /**
     * Sign-in bookkeeping is not an audited change.
     *
     * @return list<string>
     */
    protected function auditExcept(): array
    {
        return ['last_login_at', 'last_login_ip', 'last_tenant_id'];
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function lastTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'last_tenant_id');
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /** Active membership in the given tenant (bypasses the tenant scope on purpose). */
    public function membershipIn(Tenant $tenant): ?Membership
    {
        return Membership::acrossTenants()
            ->where('tenant_id', $tenant->getKey())
            ->where('user_id', $this->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }

    /**
     * Tenants this user can enter right now: active membership + accessible tenant.
     *
     * @return Collection<int, Tenant>
     */
    public function accessibleTenants(): Collection
    {
        $tenantIds = Membership::acrossTenants()
            ->where('user_id', $this->getKey())
            ->where('status', MembershipStatus::Active->value)
            ->pluck('tenant_id');

        return Tenant::query()
            ->whereKey($tenantIds)
            ->orderBy('name')
            ->get()
            ->filter(static fn (Tenant $tenant): bool => $tenant->isAccessible())
            ->values();
    }
}
