<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\RecurringSchedule;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\Core\CoreSeeder;

it('runs a recurring schedule once per occurrence and moves to the next date', function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00', 'Africa/Nairobi')->utc()); // Monday
    $tenant = Tenant::factory()->ofType('eye_clinic')->create(['slug' => 'eye']);
    BusinessPacks::apply($tenant);
    $owner = User::factory()->memberOf($tenant, owner: true)->create();
    resolve(CurrentTenant::class)->runAs($tenant, function (): void {
        ChannelProvider::factory()->create();
        Person::factory()->count(2)->create();
    });

    $this->actingAs($owner)->post('/t/eye/recurring', ['name' => 'Monday hello', 'rrule' => 'FREQ=WEEKLY;BYDAY=MO', 'send_time' => '09:00', 'audience' => 'all_people', 'template_key' => 'birthday', 'category' => 'transactional', 'is_active' => true])->assertSessionHasNoErrors();
    $schedule = RecurringSchedule::acrossTenants()->where('name', 'Monday hello')->sole();
    expect($schedule->next_run_at?->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'))->toBe('2026-12-07 09:00');

    $this->travelTo(CarbonImmutable::parse('2026-12-07 09:01', 'Africa/Nairobi')->utc());
    $this->artisan('remindwise:schedule-triggers')->assertSuccessful();
    $this->artisan('remindwise:schedule-triggers')->assertSuccessful();

    expect(Message::acrossTenants()->where('source_id', $schedule->id)->count())->toBe(2)
        ->and($schedule->fresh()->next_run_at?->setTimezone('Africa/Nairobi')->format('Y-m-d H:i'))->toBe('2026-12-14 09:00');
    $this->get('/t/eye/recurring')->assertOk();
    $this->postJson('/t/eye/recurring/preview', ['rrule' => 'FREQ=MONTHLY;BYMONTHDAY=1', 'send_time' => '09:00'])->assertOk()->assertJsonCount(5);
});
