<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\AppointmentType;
use Database\Factories\Concerns\ResolvesTenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    use ResolvesTenant;

    protected $model = Appointment::class;

    public function definition(): array
    {
        return [
            'tenant_id' => $this->currentTenantOrNew(),
            'person_id' => Person::factory(),
            'appointment_type_id' => AppointmentType::factory(),
            'starts_at' => $start = now()->addDays(fake()->numberBetween(1, 20))->setTime(fake()->numberBetween(8, 16), 0),
            'ends_at' => $start->copy()->addMinutes(30),
            'status' => 'booked',
            'confirmation_status' => 'pending',
            'source' => 'staff',
        ];
    }
}
