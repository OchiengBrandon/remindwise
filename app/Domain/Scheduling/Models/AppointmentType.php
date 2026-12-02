<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property array<string, mixed> $name
 * @property int $duration_minutes
 * @property string $color
 * @property array<string, mixed>|null $prep_instructions
 * @property string|null $recall_interval
 * @property bool $is_active
 * @property int $sort_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(AppointmentTypeFactory::class)]
class AppointmentType extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<AppointmentTypeFactory> */
    use HasFactory;

    protected $fillable = ['key', 'name', 'duration_minutes', 'color', 'prep_instructions', 'recall_interval', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'prep_instructions' => 'array',
            'is_active' => 'boolean',
            'duration_minutes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function label(string $locale): string
    {
        return $this->name[$locale] ?? $this->name['en'] ?? $this->key;
    }
}
