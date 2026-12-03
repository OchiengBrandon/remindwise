<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Support\Facades\Settings;
use Carbon\CarbonImmutable;
use Database\Factories\IntegrationLogFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;

/**
 * One request to or from an integration, with secrets masked (spec 13 §1 integration_logs).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $connection_id
 * @property string $direction
 * @property string $method
 * @property string $url
 * @property int|null $status_code
 * @property int|null $duration_ms
 * @property array<string, mixed>|null $request
 * @property array<string, mixed>|null $response
 * @property string|null $error
 * @property CarbonImmutable $created_at
 */
#[UseFactory(IntegrationLogFactory::class)]
class IntegrationLog extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<IntegrationLogFactory> */
    use HasFactory;

    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['connection_id', 'direction', 'method', 'url', 'status_code', 'duration_ms', 'request', 'response', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['request' => 'array', 'response' => 'array', 'created_at' => 'immutable_datetime', 'status_code' => 'integer', 'duration_ms' => 'integer'];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::acrossTenants()->where('created_at', '<', now()->subDays(Settings::get('integrations.logs.retention_days')->int()));
    }
}
