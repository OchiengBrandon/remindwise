<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\IntegrationLinkFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Pairs a local record with its copy in an external system (e.g. appointment ⇄ calendar event).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $connection_id
 * @property string $local_type
 * @property string $local_id
 * @property string $remote_id
 * @property string|null $remote_version
 * @property CarbonImmutable|null $synced_at
 */
#[UseFactory(IntegrationLinkFactory::class)]
class IntegrationLink extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<IntegrationLinkFactory> */
    use HasFactory;

    protected $fillable = ['connection_id', 'local_type', 'local_id', 'remote_id', 'remote_version', 'synced_at'];

    protected function casts(): array
    {
        return ['synced_at' => 'immutable_datetime'];
    }
}
