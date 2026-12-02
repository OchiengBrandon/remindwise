<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Models\AppointmentType;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Support\Collection;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->ofType('eye_clinic')->create(['slug' => 'eye']);
    BusinessPacks::apply($this->tenant);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->person, $this->type] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        tap(Person::factory()->create(['first_name' => 'Wanjiru', 'preferred_language' => 'en']), fn () => ChannelProvider::factory()->create()),
        AppointmentType::query()->where('key', 'comprehensive_exam')->sole(),
    ]);
});

function reminders(): Collection
{
    return Message::acrossTenants()->where('source_type', 'reminder_rule')->orderBy('scheduled_for')->get();
}

it('confirms the booking, schedules reminders, and replans on reschedule and cancel', function (): void {
    $start = now()->setTimezone('Africa/Nairobi')->addDays(5)->setTime(10, 0);
    $this->actingAs($this->owner)->post('/t/eye/appointments', ['person_id' => $this->person->id, 'appointment_type_id' => $this->type->id, 'starts_at' => $start->toIso8601String()]);

    $all = reminders();
    expect($all->where('template_key', 'appt_booked')->first()?->status)->toBe('delivered')
        ->and($all->where('template_key', 'appt_reminder_2d')->first()?->scheduled_for->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'))->toBe($start->subDays(2)->format('Y-m-d').' 09:00')
        ->and($all->where('template_key', 'appt_reminder_same_day')->first()?->status)->toBe('scheduled');

    $appointment = Appointment::acrossTenants()->sole();
    $this->put("/t/eye/appointments/{$appointment->id}", ['person_id' => $this->person->id, 'appointment_type_id' => $this->type->id, 'starts_at' => $start->addDays(2)->toIso8601String()]);
    expect(reminders()->where('template_key', 'appt_reminder_2d')->pluck('status')->sort()->values()->all())->toBe(['cancelled', 'scheduled'])
        ->and(reminders()->where('template_key', 'appt_reschedule_ack')->count())->toBe(1);

    $this->put("/t/eye/appointments/{$appointment->id}/status", ['status' => 'cancelled', 'reason' => 'patient_request']);
    expect(reminders()->whereIn('status', ['scheduled', 'queued'])->count())->toBe(0)
        ->and(reminders()->where('template_key', 'appt_cancelled')->first()?->status)->toBe('delivered');
});

it('sends order ready notices and stops the chase when collected', function (): void {
    $order = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Order::factory()->create(['person_id' => $this->person->id, 'stage' => 'in_lab']));
    $this->actingAs($this->owner)->put("/t/eye/orders/{$order->id}/stage", ['stage' => 'ready_for_collection']);

    expect(reminders()->where('template_key', 'specs_ready')->first()?->body_rendered)->toContain($order->number)
        ->and(reminders()->where('template_key', 'specs_uncollected_7d')->first()?->status)->toBe('scheduled');

    $this->put("/t/eye/orders/{$order->id}/stage", ['stage' => 'collected']);
    expect(reminders()->where('template_key', 'specs_uncollected_7d')->first()?->status)->toBe('cancelled');
});

it('plans recall and birthday messages once from the date scan', function (): void {
    $today = now()->setTimezone('Africa/Nairobi');
    resolve(CurrentTenant::class)->runAs($this->tenant, function () use ($today): void {
        $this->person->forceFill(['recall_due_at' => $today->addDays(14)->toDateString(), 'date_of_birth' => $today->subYears(30)->toDateString()])->saveQuietly();
    });

    $this->artisan('remindwise:date-triggers')->assertSuccessful();
    $this->artisan('remindwise:date-triggers')->assertSuccessful();

    expect(reminders()->where('template_key', 'annual_recall')->count())->toBe(1)
        ->and(reminders()->where('template_key', 'birthday')->count())->toBe(1);
    $this->actingAs($this->owner)->get('/t/eye/reminders')->assertOk();
});
