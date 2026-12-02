<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\ConsentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $person_id
 * @property string $channel
 * @property string $category
 * @property string $status
 * @property string $source
 * @property array<string, mixed>|null $evidence
 * @property string|null $recorded_by
 * @property CarbonImmutable $recorded_at
 */
#[UseFactory(ConsentFactory::class)]
class Consent extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<ConsentFactory> */
    use HasFactory;

    protected $fillable = ['person_id', 'channel', 'category', 'status', 'source', 'evidence', 'recorded_by', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    public $timestamps = false;
}
