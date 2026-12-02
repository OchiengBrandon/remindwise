<?php

declare(strict_types=1);

namespace App\Domain\Audit\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\ActivityFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Context;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * Audit trail entry (spec 01 §7). Tenant-scoped like every tenant model; `tenant_id = null` rows
 * are platform-level. Impersonation, IP and correlation id are captured automatically.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string|null $impersonated_by
 * @property string|null $impersonation_id
 * @property string|null $ip_address
 * @property string|null $correlation_id
 */
#[UseFactory(ActivityFactory::class)]
class Activity extends SpatieActivity
{
    use BelongsToTenant;

    /** @use HasFactory<ActivityFactory> */
    use HasFactory;

    use HasUlids;

    protected static function booted(): void
    {
        static::creating(function (Activity $activity): void {
            $impersonatedBy = Context::get('impersonated_by');
            $impersonationId = Context::get('impersonation_id');
            $correlation = Context::get('correlation_id');

            $activity->impersonated_by ??= is_string($impersonatedBy) ? $impersonatedBy : null;
            $activity->impersonation_id ??= is_string($impersonationId) ? $impersonationId : null;
            $activity->correlation_id ??= is_string($correlation) ? $correlation : null;
            $activity->ip_address ??= request()->ip();
        });
    }

    /** @return array{old: array<string, mixed>, new: array<string, mixed>} */
    public function diff(): array
    {
        $properties = $this->properties?->toArray() ?? [];
        $old = $properties['old'] ?? [];
        $new = $properties['attributes'] ?? [];

        return [
            'old' => is_array($old) ? $old : [],
            'new' => is_array($new) ? $new : [],
        ];
    }
}
