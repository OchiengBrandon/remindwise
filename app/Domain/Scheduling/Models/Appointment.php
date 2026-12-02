<?php

declare(strict_types=1);

namespace App\Domain\Scheduling\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\AppointmentFactory;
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
 * @property string|null $appointment_type_id
 * @property string|null $primary_user_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $status
 * @property string $confirmation_status
 * @property string $source
 * @property string|null $booked_by
 * @property string|null $rescheduled_from_id
 * @property string|null $cancellation_reason
 * @property string|null $notes
 * @property CarbonImmutable|null $checked_in_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $no_show_marked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[UseFactory(AppointmentFactory::class)]
class Appointment extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<AppointmentFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['branch_id', 'person_id', 'appointment_type_id', 'primary_user_id', 'starts_at', 'ends_at', 'status', 'confirmation_status', 'source', 'booked_by', 'rescheduled_from_id', 'cancellation_reason', 'notes', 'checked_in_at', 'completed_at', 'no_show_marked_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'no_show_marked_at' => 'immutable_datetime',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<AppointmentType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(AppointmentType::class, 'appointment_type_id');
    }

    /** @return BelongsTo<User, $this> */
    public function practitioner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_user_id');
    }
}
