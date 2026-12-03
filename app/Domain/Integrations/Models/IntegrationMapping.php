<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Database\Factories\IntegrationMappingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Field mapping between an external payload path and a Remindwise target (spec 13 §1).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $connection_id
 * @property string $direction
 * @property string $source_path
 * @property string $target
 * @property array{format?: string, map?: array<string, string>, default?: string}|null $transform
 * @property bool $is_key
 * @property int $sort_order
 */
#[UseFactory(IntegrationMappingFactory::class)]
class IntegrationMapping extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<IntegrationMappingFactory> */
    use HasFactory;

    protected $fillable = ['connection_id', 'direction', 'source_path', 'target', 'transform', 'is_key', 'sort_order'];

    protected function casts(): array
    {
        return ['transform' => 'array', 'is_key' => 'boolean', 'sort_order' => 'integer'];
    }
}
