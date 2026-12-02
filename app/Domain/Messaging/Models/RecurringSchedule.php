<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\RecurringScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $rrule
 * @property string $send_time
 * @property string $audience
 * @property string $template_key
 * @property string $category
 * @property CarbonImmutable|null $next_run_at
 * @property CarbonImmutable|null $last_run_at
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[UseFactory(RecurringScheduleFactory::class)]
class RecurringSchedule extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<RecurringScheduleFactory> */
    use HasFactory;

    protected $fillable = ['name', 'rrule', 'send_time', 'audience', 'template_key', 'category', 'next_run_at', 'last_run_at', 'is_active'];

    protected function casts(): array
    {
        return [
            'next_run_at' => 'immutable_datetime',
            'last_run_at' => 'immutable_datetime',
            'is_active' => 'boolean',
        ];
    }
}
