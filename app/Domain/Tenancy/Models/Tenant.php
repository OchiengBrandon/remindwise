<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Audit\Models\Activity;
use App\Domain\Identity\Models\Membership;
use App\Domain\Platform\Models\Plan;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business using Remindwise (spec 01 §2). Settings remain the source of truth for timezone;
 * the column is a copy taken at creation for fast scheduling queries.
 *
 * @property string $id
 * @property string $slug
 * @property string $name
 * @property string $business_type_key
 * @property TenantStatus $status
 * @property string|null $plan_id
 * @property string $timezone
 * @property array<string, mixed>|null $onboarding_state
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $suspension_reason
 * @property CarbonImmutable|null $closed_at
 * @property string|null $data_region
 */
#[UseFactory(TenantFactory::class)]
class Tenant extends Model
{
    use Audited;

    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'slug', 'name', 'business_type_key', 'status', 'plan_id', 'timezone',
        'onboarding_state', 'trial_ends_at', 'data_region',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'onboarding_state' => 'array',
            'trial_ends_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasOne<Branch, $this> */
    public function defaultBranch(): HasOne
    {
        return $this->hasOne(Branch::class)->where('is_default', true);
    }

    /** @return HasMany<TenantDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(TenantDomain::class);
    }

    /** Changes to a tenant belong to that tenant's audit trail. */
    public function tapActivity(Activity $activity, string $eventName): void
    {
        // A force-deleted tenant no longer exists; its deletion stays in the platform trail.
        $activity->tenant_id = $this->exists ? $this->getKey() : null;
    }

    public function isAccessible(): bool
    {
        return $this->status->allowsAccess();
    }
}
