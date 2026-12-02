<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Concerns;

use App\Domain\Tenancy\Exceptions\TenantMismatch;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Scopes\TenantScope;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned models: global scope + automatic `tenant_id` + guard against writing into
 * another tenant while one is active (CLAUDE.md §4).
 *
 * @mixin Model
 *
 * @property string $tenant_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $current = resolve(CurrentTenant::class)->id();
            $given = $model->getAttribute('tenant_id');

            if ($given === null || $given === '') {
                if ($current !== null) {
                    $model->setAttribute('tenant_id', $current);
                }

                return;
            }

            if ($current !== null && $given !== $current) {
                throw TenantMismatch::forModel($model::class, is_string($given) ? $given : null, $current);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                $original = $model->getOriginal('tenant_id');

                throw TenantMismatch::forModel($model::class, is_string($original) ? $original : null, resolve(CurrentTenant::class)->id());
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Query across all tenants (platform operations only).
     *
     * @return Builder<static>
     */
    public static function acrossTenants(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }
}
