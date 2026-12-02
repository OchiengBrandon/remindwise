<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\ReminderRuleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $trigger
 * @property int $offset_minutes
 * @property string|null $send_time
 * @property string $template_key
 * @property string $category
 * @property bool $is_active
 * @property int $sort_order
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(ReminderRuleFactory::class)]
class ReminderRule extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<ReminderRuleFactory> */
    use HasFactory;

    protected $fillable = ['name', 'trigger', 'offset_minutes', 'send_time', 'template_key', 'category', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'offset_minutes' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
