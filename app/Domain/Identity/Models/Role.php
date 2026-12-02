<?php

declare(strict_types=1);

namespace App\Domain\Identity\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Tenant-owned role (spatie teams mode, team = tenant). Roles and their permission matrices
 * are data seeded by business packs and editable by tenants (spec 01 §3).
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $guard_name
 * @property string|null $description
 * @property string|null $pack_key
 * @property bool $is_locked
 */
#[UseFactory(RoleFactory::class)]
class Role extends SpatieRole
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_locked' => 'boolean'];
    }
}
