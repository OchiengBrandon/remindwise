<?php

declare(strict_types=1);

use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\BusinessPacks;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;

it('renders the pack templates in the person language and previews with sample data', function (): void {
    $this->seed(CoreSeeder::class);
    $tenant = Tenant::factory()->ofType('eye_clinic')->create(['slug' => 'eye']);
    BusinessPacks::apply($tenant);
    $owner = User::factory()->memberOf($tenant, owner: true)->create();

    $message = resolve(CurrentTenant::class)->runAs($tenant, function () {
        ChannelProvider::factory()->create();
        $person = Person::factory()->create(['first_name' => 'Juma', 'preferred_language' => 'sw']);
        $appointment = Appointment::factory()->create(['person_id' => $person->id]);

        return resolve(QueueMessage::class)->handle(['person' => $person, 'appointment' => $appointment, 'template_key' => 'appt_booked', 'category' => 'transactional', 'source_type' => 'manual']);
    });

    expect($message->body_rendered)->toStartWith('Habari Juma, miadi yako ya')->and($message->body_rendered)->not->toContain('{{');

    $this->actingAs($owner)->postJson('/t/eye/sms/templates/preview', ['body' => 'Hi {{person.first_name}} {{nope.var}}'])
        ->assertOk()->assertJsonPath('rendered', 'Hi Amina ')->assertJsonPath('unknown', ['nope.var']);
    $this->get('/t/eye/sms/templates')->assertOk();
});
