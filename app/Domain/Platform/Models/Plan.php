<?php

declare(strict_types=1);

namespace App\Domain\Platform\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\Model;
use App\Support\Money\Money;
use App\Support\Money\MoneyCast;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Subscription plan (platform data, spec 01 §3). Limits are data, checked by feature flags/usage.
 *
 * @property string $id
 * @property string $key
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 * @property array<string, mixed> $limits
 * @property int $price_minor
 * @property string $currency
 * @property Money|null $price
 * @property string $billing_period
 * @property bool $is_public
 * @property bool $is_active
 * @property int $sort_order
 */
#[UseFactory(PlanFactory::class)]
class Plan extends Model
{
    use Audited;

    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    protected $fillable = ['key', 'name', 'description', 'limits', 'price_minor', 'currency', 'billing_period', 'is_public', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'limits' => 'array',
            'price_minor' => 'integer',
            'price' => MoneyCast::class.':price_minor,currency',
            'is_public' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<Tenant, $this> */
    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    public function label(string $locale): string
    {
        return $this->name[$locale] ?? $this->name['en'] ?? $this->key;
    }

    public function limit(string $key): mixed
    {
        return $this->limits[$key] ?? null;
    }
}
