<?php

declare(strict_types=1);

namespace App\Domain\Records\Models;

use App\Domain\Audit\Concerns\Audited;
use App\Domain\Orders\Models\Order;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\Model;
use App\Support\Crypto\BlindIndex;
use Carbon\CarbonImmutable;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $id
 * @property string $id
 * @property string $tenant_id
 * @property string|null $branch_id
 * @property string $number
 * @property string|null $title
 * @property string $first_name
 * @property string|null $middle_name
 * @property string|null $last_name
 * @property string $display_name
 * @property string|null $gender
 * @property CarbonImmutable|null $date_of_birth
 * @property string|null $phone_primary
 * @property string|null $phone_primary_hash
 * @property string|null $email
 * @property string|null $email_hash
 * @property string|null $national_id
 * @property string|null $national_id_hash
 * @property string|null $preferred_language
 * @property string|null $address_line
 * @property string|null $town
 * @property string $source
 * @property string $status
 * @property CarbonImmutable|null $last_visit_at
 * @property CarbonImmutable|null $next_appointment_at
 * @property CarbonImmutable|null $recall_due_at
 * @property CarbonImmutable|null $last_message_at
 * @property int $lifetime_visits
 * @property int $no_show_count
 * @property array<string, mixed>|null $attributes
 * @property string|null $notes
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[UseFactory(PersonFactory::class)]
class Person extends Model
{
    use Audited;
    use BelongsToTenant;

    /** @use HasFactory<PersonFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'people';

    protected $fillable = ['branch_id', 'number', 'title', 'first_name', 'middle_name', 'last_name', 'display_name', 'gender', 'date_of_birth', 'phone_primary', 'email', 'national_id', 'preferred_language', 'address_line', 'town', 'source', 'status', 'last_visit_at', 'next_appointment_at', 'recall_due_at', 'last_message_at', 'lifetime_visits', 'no_show_count', 'attributes', 'notes', 'created_by'];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'immutable_date',
            'phone_primary' => 'encrypted',
            'email' => 'encrypted',
            'national_id' => 'encrypted',
            'last_visit_at' => 'immutable_datetime',
            'next_appointment_at' => 'immutable_datetime',
            'recall_due_at' => 'immutable_date',
            'last_message_at' => 'immutable_datetime',
            'attributes' => 'array',
            'notes' => 'encrypted',
        ];
    }

    /** @return HasMany<Appointment, $this> */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    protected static function booted(): void
    {
        // Blind indexes and display name stay in step with the encrypted fields.
        static::saving(static function (self $person): void {
            $person->setAttribute('phone_primary_hash', BlindIndex::of($person->phone_primary));
            $person->setAttribute('email_hash', BlindIndex::of($person->email));
            $person->setAttribute('national_id_hash', BlindIndex::of($person->national_id));
            $person->display_name = trim(implode(' ', array_filter([$person->first_name, $person->middle_name, $person->last_name])));
        });
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['phone_primary', 'phone_primary_hash', 'email', 'email_hash', 'national_id', 'national_id_hash', 'notes'];
    }
}
