<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\AppointmentTypeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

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
