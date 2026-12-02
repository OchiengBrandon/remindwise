<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\NumberSequenceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $entity_key
 * @property string $period
 * @property int $next_value
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(NumberSequenceFactory::class)]
class NumberSequence extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<NumberSequenceFactory> */
    use HasFactory;

    protected $fillable = ['entity_key', 'period', 'next_value'];

    protected function casts(): array
    {
        return [
            'next_value' => 'integer',
        ];
    }
}
