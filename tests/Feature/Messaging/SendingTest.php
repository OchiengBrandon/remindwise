<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->provider, $this->a, $this->b] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        ChannelProvider::factory()->create(),
        Person::factory()->create(['first_name' => 'Ann', 'phone_primary' => '+254711000001']),
        Person::factory()->create(['first_name' => 'Ben', 'phone_primary' => '+254711000002']),
    ]);
});

it('reviews and sends to people and typed numbers, skipping opt-outs and duplicates', function (): void {
    $this->actingAs($this->owner)->post("/t/eye/people/{$this->b->id}/consent", ['category' => 'reminder', 'granted' => false]);
    $payload = ['audience' => 'all_people', 'person_ids' => [], 'numbers' => ['0711000001', '0799000000', 'bad'], 'category' => 'reminder', 'body' => 'Hi {{person.first_name|default:"there"}}', 'template_key' => null];

    $this->postJson('/t/eye/sms/send/review', $payload)->assertOk()
        ->assertJsonPath('will_send', 2)->assertJsonPath('skipped.opted_out', 1)->assertJsonPath('skipped.duplicate', 1)->assertJsonPath('skipped.invalid_address', 1);

    $this->post('/t/eye/sms/send', $payload)->assertRedirect();
    $sent = Message::acrossTenants()->where('status', 'delivered')->get();
    expect($sent)->toHaveCount(2)->and($sent->pluck('body_rendered')->sort()->values()->all())->toBe(['Hi Ann', 'Hi there']);
    $this->get('/t/eye/sms/outbox')->assertOk();
});

it('opts people out by STOP reply and back in by START', function (): void {
    $this->get("/webhooks/sms/inbound/{$this->provider->id}/{$this->provider->dlr_secret}?from=254711000001&text=stop please")->assertOk();
    $this->actingAs($this->owner)->post('/t/eye/sms/send', ['audience' => 'selected', 'person_ids' => [$this->a->id], 'numbers' => [], 'category' => 'reminder', 'body' => 'Reminder', 'template_key' => null]);
    expect(Message::acrossTenants()->where('direction', 'outbound')->sole())->status->toBe('skipped')->skip_reason->toBe('opted_out');

    $this->get("/webhooks/sms/inbound/{$this->provider->id}/{$this->provider->dlr_secret}?from=0711000001&text=START")->assertOk();
    $this->post('/t/eye/sms/send', ['audience' => 'selected', 'person_ids' => [$this->a->id], 'numbers' => [], 'category' => 'reminder', 'body' => 'Reminder', 'template_key' => null]);
    expect(Message::acrossTenants()->where('status', 'delivered')->count())->toBe(1);
});
