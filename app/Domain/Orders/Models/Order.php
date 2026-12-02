<?php

declare(strict_types=1);

namespace App\Domain\Orders\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use Carbon\CarbonImmutable;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string|null $branch_id
 * @property string $person_id
 * @property string $number
 * @property string $stage
 * @property array<string, mixed>|null $attributes
 * @property CarbonImmutable|null $promised_date
 * @property int $total_minor
 * @property int $paid_minor
 * @property string $currency
 * @property string|null $notes
 * @property CarbonImmutable|null $stage_changed_at
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $collected_at
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[UseFactory(OrderFactory::class)]
class Order extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['branch_id', 'person_id', 'number', 'stage', 'attributes', 'promised_date', 'total_minor', 'paid_minor', 'currency', 'notes', 'stage_changed_at', 'ready_at', 'collected_at', 'created_by'];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'promised_date' => 'immutable_date',
            'total_minor' => 'integer',
            'paid_minor' => 'integer',
            'stage_changed_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'collected_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function balanceMinor(): int
    {
        return max(0, $this->total_minor - $this->paid_minor);
    }
}
