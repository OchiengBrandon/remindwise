<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Clock\Clock;
use App\Support\Clock\FrozenClock;
use Carbon\CarbonImmutable;
use Database\Seeders\Core\CoreSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    // 2026-12-10 08:00 in Nairobi (UTC+3).
    $this->app->instance(Clock::class, new FrozenClock('2026-12-10 05:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'eye', 'timezone' => 'Africa/Nairobi']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
});

it('counts the dashboard chart figures per local day of the workspace', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        $person = Person::factory()->create();
        $book = fn (string $utc, array $extra = []) => Appointment::factory()->create([
            'person_id' => $person->id, 'starts_at' => $utc, 'ends_at' => CarbonImmutable::parse($utc)->addMinutes(30), ...$extra,
        ]);
        // 22:30 UTC on the 8th is already the 9th in Nairobi.
        $book('2026-12-08 22:30:00');
        $book('2026-12-09 06:00:00', ['status' => StatusPipeline::firstOf('cancelled')]);
        $book('2026-12-11 06:00:00', ['status' => StatusPipeline::firstOf('open'), 'confirmation_status' => 'confirmed']);
        $book('2026-12-11 07:00:00', ['status' => StatusPipeline::firstOf('open'), 'confirmation_status' => 'pending']);

        Message::factory()->create(['status' => 'delivered', 'created_at' => '2026-12-09 10:00:00']);
        Message::factory()->create(['status' => 'failed', 'created_at' => '2026-12-09 11:00:00']);
        Message::factory()->create(['status' => 'queued', 'created_at' => '2026-12-09 11:00:00']);
    });

    $this->actingAs($this->owner)->get('/t/eye/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->component('dashboard')
        ->has('trend', 14)
        ->where('trend.13.date', '2026-12-10')
        ->where('trend.12', ['date' => '2026-12-09', 'appointments' => 1, 'sent' => 2, 'delivered' => 1, 'failed' => 1])
        ->has('ahead', 7)
        ->where('ahead.0.date', '2026-12-10')
        ->where('ahead.1', ['date' => '2026-12-11', 'confirmed' => 1, 'pending' => 1]));
});

it('never counts another workspace in the charts', function (): void {
    $other = Tenant::factory()->create(['timezone' => 'Africa/Nairobi']);
    resolve(CurrentTenant::class)->runAs($other, fn () => Message::factory()->create(['status' => 'delivered', 'created_at' => '2026-12-09 10:00:00']));

    $this->actingAs($this->owner)->get('/t/eye/dashboard')->assertInertia(fn (Assert $page): Assert => $page
        ->where('trend.12.sent', 0));
});
