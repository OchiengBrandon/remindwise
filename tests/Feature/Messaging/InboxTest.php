<?php

declare(strict_types=1);

use App\Domain\Messaging\Events\MessageReceived;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Conversation;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\SmsTemplate;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->provider, $this->person, $this->appointment] = resolve(CurrentTenant::class)->runAs($this->tenant, function (): array {
        $person = Person::factory()->create(['first_name' => 'Ann', 'phone_primary' => '+254711000001', 'preferred_language' => 'en']);
        SmsTemplate::factory()->create(['key' => 'appt_confirmed_ack', 'body' => 'Thanks {{person.first_name}}, confirmed.']);
        SmsTemplate::factory()->create(['key' => 'appt_reschedule_request_ack', 'body' => 'We will call you.']);

        return [
            ChannelProvider::factory()->create(),
            $person,
            Appointment::factory()->create(['person_id' => $person->id, 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addMinutes(30)]),
        ];
    });
    $this->inbound = fn (string $text, string $from = '0711000001', ?string $id = null) => $this->get("/webhooks/sms/inbound/{$this->provider->id}/{$this->provider->dlr_secret}?".http_build_query(array_filter(['from' => $from, 'text' => $text, 'id' => $id])))->assertOk();
});

it('confirms the next appointment from a YES reply, acknowledges once and files it as resolved', function (): void {
    Event::fake([MessageReceived::class]);
    ($this->inbound)('yes!', '254711000001', 'p-1');
    ($this->inbound)('yes!', '254711000001', 'p-1'); // provider retry: ignored

    expect($this->appointment->fresh())->status->toBe('confirmed')->confirmation_status->toBe('confirmed');
    $inbound = Message::acrossTenants()->where('direction', 'inbound')->get();
    expect($inbound)->toHaveCount(1)->and($inbound->first()->recipient_id)->toBe($this->person->id);
    expect(Message::acrossTenants()->where('direction', 'outbound')->pluck('body_rendered')->all())->toBe(['Thanks Ann, confirmed.']);

    $conversation = Conversation::acrossTenants()->sole();
    expect($conversation)->status->toBe('resolved')->labels->toBe(['confirm'])->unread_count->toBe(1);
    Event::assertDispatched(MessageReceived::class, fn (MessageReceived $e): bool => $e->action === 'confirm');
});

it('flags a reschedule request for staff, who read and reply from the inbox', function (): void {
    ($this->inbound)('R please call');
    expect($this->appointment->fresh()->confirmation_status)->toBe('reschedule_requested');
    $conversation = Conversation::acrossTenants()->sole();
    expect($conversation->status)->toBe('open');

    $this->actingAs($this->owner)->get('/t/eye/inbox')->assertInertia(fn (Assert $p): Assert => $p
        ->component('messaging/inbox')->where('counts.unread', 1)->where('conversations.data.0.labels', ['reschedule']));
    $this->get('/t/eye/inbox?c='.$conversation->id)->assertInertia(fn (Assert $p): Assert => $p
        ->where('selected.person.id', $this->person->id)->has('selected.messages', 2));
    expect($conversation->fresh()->unread_count)->toBe(0);

    $this->post("/t/eye/inbox/{$conversation->id}/reply", ['body' => 'Is Friday 10am ok?'])->assertRedirect();
    expect(Message::acrossTenants()->where('source_type', 'inbox')->sole())
        ->recipient_id->toBe($this->person->id)->body_rendered->toBe('Is Friday 10am ok?');
    expect($conversation->fresh()->assigned_user_id)->toBe($this->owner->id);

    $this->patch("/t/eye/inbox/{$conversation->id}", ['status' => 'resolved'])->assertRedirect();
    $this->patch("/t/eye/inbox/{$conversation->id}", ['status' => 'snoozed'])->assertSessionHasErrors('snoozed_until');
    expect($conversation->fresh()->status)->toBe('resolved');
});

it('keeps unknown numbers in the inbox and cancels on decline when configured', function (): void {
    ($this->inbound)('Hello, what time do you open?', '0722000999');
    $unknown = Conversation::acrossTenants()->sole();
    expect($unknown->party_id)->toBeNull()->and($unknown->status)->toBe('open');
    $this->actingAs($this->owner)->get('/t/eye/inbox?filter=unknown')->assertInertia(fn (Assert $p): Assert => $p->has('conversations.data', 1));

    Settings::set('messaging.decline.action', 'cancel', Scope::tenant($this->tenant), 'test');
    ($this->inbound)('NO');
    expect($this->appointment->fresh())->status->toBe('cancelled')->confirmation_status->toBe('declined');
});

it('denies the inbox without permission and isolates workspaces', function (): void {
    ($this->inbound)('hi');
    $conversation = Conversation::acrossTenants()->sole();
    $member = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($member)->get('/t/eye/inbox')->assertForbidden();
    $this->post("/t/eye/inbox/{$conversation->id}/reply", ['body' => 'x'])->assertForbidden();

    $other = Tenant::factory()->create(['slug' => 'other']);
    $outsider = User::factory()->memberOf($other, owner: true)->create();
    $this->actingAs($outsider)->post("/t/other/inbox/{$conversation->id}/reply", ['body' => 'x'])->assertNotFound();
    $this->get('/t/other/inbox?filter=all')->assertInertia(fn (Assert $p): Assert => $p->has('conversations.data', 0));
});
