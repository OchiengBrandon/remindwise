<?php

declare(strict_types=1);

use App\Domain\Orders\Events\OrderStageChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Records\Models\Person;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Support\Facades\Event;

it('creates numbered orders and moves them to ready with an event', function (): void {
    $this->seed(CoreSeeder::class);
    $tenant = Tenant::factory()->create(['slug' => 'eye']);
    $owner = User::factory()->memberOf($tenant, owner: true)->create();
    $person = resolve(CurrentTenant::class)->runAs($tenant, fn () => Person::factory()->create());
    Event::fake([OrderStageChanged::class]);

    $this->actingAs($owner)->post('/t/eye/orders', ['person_id' => $person->id, 'attributes' => ['description' => 'Frames'], 'total_minor' => 1000000, 'paid_minor' => 400000])->assertSessionHasNoErrors();
    $order = Order::acrossTenants()->sole();
    expect($order->number)->toMatch('/^ORD-\d{4}-00001$/')->and($order->balanceMinor())->toBe(600000);

    $this->put("/t/eye/orders/{$order->id}/stage", ['stage' => 'ready'])->assertSessionHasNoErrors();
    expect($order->fresh()->ready_at)->not->toBeNull();
    Event::assertDispatched(OrderStageChanged::class, fn (OrderStageChanged $e): bool => $e->stage === 'ready');
    $this->get('/t/eye/orders')->assertOk();
});
