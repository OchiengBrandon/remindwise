<?php

declare(strict_types=1);

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Records\Events\GroupMembershipChanged;
use App\Domain\Records\Models\Group;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(11, 0)->utc());
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    [$this->a, $this->b] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Otieno', 'email' => 'ann@example.net', 'phone_primary' => '+254711000001']),
        Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Kamau', 'email' => 'ben@example.net', 'phone_primary' => '+254711000002']),
    ]);
});

it('creates a fixed group, adds and removes members with audit and events', function (): void {
    Event::fake([GroupMembershipChanged::class]);
    $this->actingAs($this->owner)->post('/t/eye/groups', ['name' => 'Diabetic patients', 'type' => 'static', 'color' => '#0EA5E9'])->assertRedirect();
    $group = Group::acrossTenants()->sole();

    $this->post("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->a->id, $this->b->id, $this->a->id]])->assertRedirect();
    $this->post("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->a->id]]); // already a member: no-op
    expect($group->fresh()->member_count_cached)->toBe(2);

    $this->get("/t/eye/groups/{$group->id}?q=Ann")->assertInertia(fn (Assert $p): Assert => $p
        ->component('groups/show')->where('members.total', 1)->where('members.data.0.id', $this->a->id));

    $this->delete("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->b->id]])->assertRedirect();
    expect($group->fresh()->member_count_cached)->toBe(1);
    Event::assertDispatchedTimes(GroupMembershipChanged::class, 2);
    $this->assertDatabaseHas('activity_log', ['event' => 'group.member_added', 'subject_id' => $group->id]);

    $this->get("/t/eye/people/{$this->a->id}")->assertInertia(fn (Assert $p): Assert => $p->where('groups.0.member', true));
});

it('validates groups: unique name, rule only for smart groups, type fixed after creation', function (): void {
    $this->actingAs($this->owner)->post('/t/eye/groups', ['name' => 'Recall', 'type' => 'dynamic'])->assertSessionHasErrors('rule');
    $this->post('/t/eye/groups', ['name' => 'Recall', 'type' => 'static', 'rule' => 'recall_due_30d'])->assertSessionHasErrors('rule');
    $this->post('/t/eye/groups', ['name' => 'Recall', 'type' => 'dynamic', 'rule' => 'recall_due_30d'])->assertSessionHasNoErrors();
    $group = Group::acrossTenants()->sole();

    $this->post('/t/eye/groups', ['name' => 'Recall', 'type' => 'static'])->assertSessionHasErrors('name');
    $this->put("/t/eye/groups/{$group->id}", ['name' => 'Recall', 'type' => 'static', 'rule' => 'recall_due_30d'])->assertSessionHasErrors('type');
    $this->post("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->a->id]])->assertStatus(422);
});

it('sends a bulk SMS to a group and lists groups as audiences', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => ChannelProvider::factory()->create());
    $this->actingAs($this->owner)->post('/t/eye/groups', ['name' => 'VIP', 'type' => 'static']);
    $group = Group::acrossTenants()->sole();
    $this->post("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->b->id]]);

    $this->get('/t/eye/sms/send?audience=group:'.$group->id)->assertInertia(fn (Assert $p): Assert => $p
        ->where('preset_audience', 'group:'.$group->id)->where("group_names.{$group->id}", 'VIP'));

    $this->post('/t/eye/sms/send', ['audience' => 'group:'.$group->id, 'person_ids' => [], 'numbers' => [], 'category' => 'reminder', 'body' => 'Hi {{person.first_name}}', 'template_key' => null])->assertRedirect();
    expect(Message::acrossTenants()->pluck('body_rendered')->all())->toBe(['Hi Ben']);

    $this->post('/t/eye/sms/send', ['audience' => 'group:01JUNKUNKNOWNGROUPID000000', 'person_ids' => [], 'numbers' => [], 'category' => 'reminder', 'body' => 'x', 'template_key' => null])
        ->assertSessionHasErrors('audience');
});

it('denies members without permission and isolates workspaces', function (): void {
    $group = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Group::factory()->create());
    $viewer = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($viewer)->post('/t/eye/groups', ['name' => 'X', 'type' => 'static'])->assertForbidden();
    $this->post("/t/eye/groups/{$group->id}/members", ['person_ids' => [$this->a->id]])->assertForbidden();

    $other = Tenant::factory()->create(['slug' => 'other']);
    $outsider = User::factory()->memberOf($other, owner: true)->create();
    $this->actingAs($outsider)->get("/t/other/groups/{$group->id}")->assertNotFound();
    $this->get('/t/other/groups')->assertInertia(fn (Assert $p): Assert => $p->has('groups', 0));

    // People from another workspace cannot be added.
    $foreign = resolve(CurrentTenant::class)->runAs($other, fn () => Group::factory()->create());
    $this->post("/t/other/groups/{$foreign->id}/members", ['person_ids' => [$this->a->id]]);
    expect($foreign->members()->withoutGlobalScopes()->count())->toBe(0);
});
