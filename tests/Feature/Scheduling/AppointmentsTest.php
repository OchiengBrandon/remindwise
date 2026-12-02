<?php

declare(strict_types=1);

use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Domain\Scheduling\Models\Visit;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->person, $this->type] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [Person::factory()->create(), AppointmentType::factory()->create(['recall_interval' => 'P1Y'])]);
});

it('books, reschedules, completes with a recall date and sweeps no-shows', function (): void {
    $start = now()->addDays(3)->setTime(10, 0);
    $this->actingAs($this->owner)->post('/t/eye/appointments', ['person_id' => $this->person->id, 'appointment_type_id' => $this->type->id, 'starts_at' => $start->toIso8601String()])->assertSessionHasNoErrors();
    $appointment = Appointment::acrossTenants()->sole();
    expect($appointment->status)->toBe('booked')->and($this->person->fresh()->next_appointment_at?->toDateString())->toBe($start->toDateString());

    $this->put("/t/eye/appointments/{$appointment->id}", ['person_id' => $this->person->id, 'appointment_type_id' => $this->type->id, 'starts_at' => $start->addDay()->toIso8601String()])->assertSessionHasNoErrors();
    $this->put("/t/eye/appointments/{$appointment->id}/status", ['status' => 'arrived'])->assertSessionHasNoErrors();
    expect($appointment->fresh()->checked_in_at)->not->toBeNull();

    $this->put("/t/eye/appointments/{$appointment->id}/status", ['status' => 'completed'])->assertSessionHasNoErrors();
    expect(Visit::acrossTenants()->count())->toBe(1)
        ->and($this->person->fresh()->recall_due_at?->toDateString())->toBe(now()->addYear()->toDateString());

    $missed = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Appointment::factory()->create(['person_id' => $this->person->id, 'starts_at' => now()->subHours(3), 'ends_at' => now()->subHours(2)]));
    $this->artisan('remindwise:no-show-sweep')->assertSuccessful();
    expect($missed->fresh()->status)->toBe('no_show')->and($this->person->fresh()->no_show_count)->toBe(1);

    $this->get('/t/eye/calendar')->assertOk();
    $this->get('/t/eye/today')->assertOk();
});
