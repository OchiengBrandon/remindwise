<?php

declare(strict_types=1);

use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Jobs\DispatchDueMessages;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Models\Person;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->provider, $this->person] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        ChannelProvider::factory()->create(),
        Person::factory()->create(['first_name' => 'Ann', 'phone_primary' => '+254711000001']),
    ]);
    $this->payload = ['audience' => 'selected', 'person_ids' => [$this->person->id], 'numbers' => [], 'category' => 'reminder', 'body' => 'Hello', 'template_key' => null];
});

it('sends straight after the response instead of waiting for the queue', function (): void {
    Queue::fake();

    $this->actingAs($this->owner)->post('/t/eye/sms/send', $this->payload)->assertRedirect();

    Queue::assertNotPushed(DispatchDueMessages::class);
    expect(Message::acrossTenants()->sole()->status)->toBe('delivered');
});

it('leaves sending to the queue when immediate sending is switched off', function (): void {
    Settings::set('messaging.send_immediately', false, Scope::platform(), 'tests');
    Queue::fake();

    $this->actingAs($this->owner)->post('/t/eye/sms/send', $this->payload)->assertRedirect();

    Queue::assertPushed(DispatchDueMessages::class);
    expect(Message::acrossTenants()->sole()->status)->toBe('queued');
});

it('outside a web request (scheduler, jobs) it queues the dispatch as before', function (): void {
    Queue::fake();

    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(QueueMessage::class)->handle([
        'person' => $this->person, 'body' => 'Hi', 'category' => 'reminder', 'source_type' => 'test',
    ]));

    Queue::assertPushed(DispatchDueMessages::class);
});

it('moves the live stamps of the workspace that changed, and only that one', function (): void {
    Queue::fake();
    $other = Tenant::factory()->create(['slug' => 'salon']);
    $otherOwner = User::factory()->memberOf($other, owner: true)->create();
    $stamps = fn (User $user, string $slug, string $channels) => $this->actingAs($user)->getJson("/t/{$slug}/live?channels={$channels}")->assertOk()->json('stamps');

    $before = $stamps($this->owner, 'eye', 'messages,inbox,notifications,bogus');
    expect(array_keys($before))->toBe(['messages', 'inbox', 'notifications']);
    $otherBefore = $stamps($otherOwner, 'salon', 'messages');

    resolve(LiveStamps::class)->flush();
    $this->actingAs($this->owner)->post('/t/eye/sms/send', $this->payload);

    $after = $stamps($this->owner, 'eye', 'messages,inbox');
    expect($after['messages'])->not->toBe($before['messages'])->not->toBe('')
        ->and($after['inbox'])->toBe($before['inbox'])
        ->and($stamps($otherOwner, 'salon', 'messages'))->toBe($otherBefore);
});

it('moves the inbox stamp when a reply comes in', function (): void {
    $before = $this->actingAs($this->owner)->getJson('/t/eye/live?channels=inbox')->json('stamps.inbox');

    $this->get("/webhooks/sms/inbound/{$this->provider->id}/{$this->provider->dlr_secret}?from=254711000001&text=Thanks")->assertOk();

    expect($this->actingAs($this->owner)->getJson('/t/eye/live?channels=inbox')->json('stamps.inbox'))->not->toBe($before);
});

it('needs a signed-in member of the workspace', function (): void {
    $this->getJson('/t/eye/live?channels=messages')->assertUnauthorized();
    $stranger = User::factory()->create();
    $this->actingAs($stranger)->getJson('/t/eye/live?channels=messages')->assertForbidden();
});
