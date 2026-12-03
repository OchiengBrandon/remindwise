<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\IntegrationSyncRunFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $connection_id
 * @property string $job_key
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property string $status
 * @property array<string, int>|null $stats
 * @property string|null $error
 * @property array<string, mixed>|null $cursor
 */
#[UseFactory(IntegrationSyncRunFactory::class)]
class IntegrationSyncRun extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<IntegrationSyncRunFactory> */
    use HasFactory;

    protected $fillable = ['connection_id', 'job_key', 'started_at', 'finished_at', 'status', 'stats', 'error', 'cursor'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'stats' => 'array', 'cursor' => 'array'];
    }
}
