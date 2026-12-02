<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Models\Model;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical location of a tenant. `timezone = null` inherits the tenant setting.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address_line
 * @property string|null $town
 * @property string|null $county
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $map_url
 * @property string|null $timezone
 * @property bool $is_default
 * @property bool $is_active
 * @property array<string, mixed>|null $attributes
 */
#[UseFactory(BranchFactory::class)]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = [
        'tenant_id', 'code', 'name', 'phone', 'email', 'address_line', 'town', 'county',
        'latitude', 'longitude', 'map_url', 'timezone', 'is_default', 'is_active', 'attributes',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'attributes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Exactly one default branch per tenant: promoting one demotes the others.
        static::saved(function (Branch $branch): void {
            if ($branch->is_default && ($branch->wasRecentlyCreated || $branch->wasChanged('is_default'))) {
                static::query()
                    ->where('tenant_id', $branch->tenant_id)
                    ->whereKeyNot($branch->getKey())
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @param Builder<Branch> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** The coordinates as a map link when no explicit map_url was set. */
    public function mapLink(): ?string
    {
        if ($this->map_url !== null && $this->map_url !== '') {
            return $this->map_url;
        }

        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        return 'https://www.openstreetmap.org/?mlat='.$this->latitude.'&mlon='.$this->longitude;
    }
}
