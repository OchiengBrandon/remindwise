<?php

declare(strict_types=1);

use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLog;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    Settings::set('integrations.http.retries', 0, Scope::platform(), 'tests');
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    $this->inTenant = fn (callable $fn): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $fn);
});

it('lists the catalogue and connects an HTTP API without ever exposing the key', function (): void {
    Http::fake(['emr.example.test/*' => Http::response(['ok' => true])]);
    $this->actingAs($this->owner)->get('/t/eye/integrations')->assertInertia(fn (Assert $p): Assert => $p
        ->component('integrations/index')
        ->where('definitions', fn ($defs): bool => collect($defs)->pluck('key')->contains('http') && collect($defs)->pluck('key')->contains('slack')));

    $this->post('/t/eye/integrations', [
        'definition_key' => 'http',
        'name' => 'Clinic EMR',
        'config' => ['base_url' => 'https://emr.example.test/api', 'auth' => 'bearer', 'test_path' => '/ping'],
        'credentials' => ['token' => 'super-secret-token-123'],
    ])->assertRedirect();

    $connection = ($this->inTenant)(fn () => IntegrationConnection::query()->sole());
    expect($connection->status)->toBe('connected')->and($connection->credential('token'))->toBe('super-secret-token-123');
    Http::assertSent(fn (Request $r): bool => $r->url() === 'https://emr.example.test/api/ping' && $r->hasHeader('Authorization', 'Bearer super-secret-token-123'));

    $page = $this->get("/t/eye/integrations/{$connection->id}");
    $page->assertInertia(fn (Assert $p): Assert => $p->component('integrations/show')->where('connection.credentials_set', ['token']));
    expect($page->getContent())->not->toContain('super-secret-token-123');

    // Blank secret keeps the stored one.
    $this->put("/t/eye/integrations/{$connection->id}", ['name' => 'EMR', 'config' => ['base_url' => 'https://emr.example.test/api', 'auth' => 'bearer'], 'credentials' => ['token' => '']])->assertRedirect();
    expect($connection->fresh()->credential('token'))->toBe('super-secret-token-123');

    // Actions tester; request bodies with secrets are masked in the log.
    $this->post("/t/eye/integrations/{$connection->id}/actions/request", ['input' => ['method' => 'POST', 'path' => '/patients', 'body' => '{"name":"Ann","password":"hunter2"}']])
        ->assertSessionHasNoErrors();
    $log = ($this->inTenant)(fn () => IntegrationLog::query()->where('method', 'POST')->sole());
    expect($log->request['json'])->toBe(['name' => 'Ann', 'password' => '••••']);

    // Disconnect wipes keys; remove deletes.
    $this->delete("/t/eye/integrations/{$connection->id}")->assertRedirect();
    expect($connection->fresh()->status)->toBe('disconnected')->and($connection->fresh()->credentials)->toBe([]);
    $this->delete("/t/eye/integrations/{$connection->id}")->assertRedirect('/t/eye/integrations');
    expect(IntegrationConnection::acrossTenants()->count())->toBe(0);
});

it('masks secrets in URLs, blocks private addresses, and pauses a failing connection with an alert to chat', function (): void {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => true]),
        'down.example.test/*' => Http::response('boom', 500),
    ]);
    [$telegram, $api] = ($this->inTenant)(fn (): array => [
        IntegrationConnection::factory()->create(['definition_key' => 'telegram', 'name' => 'Staff group', 'credentials' => ['bot_token' => '123456:SECRET-BOT'], 'config' => ['chat_id' => '-100', 'api_base' => 'https://api.telegram.org', 'forward_notifications' => true]]),
        IntegrationConnection::factory()->create(['name' => 'Lab system', 'config' => ['base_url' => 'https://down.example.test', 'auth' => 'none']]),
    ]);

    $this->actingAs($this->owner)->post("/t/eye/integrations/{$telegram->id}/test")->assertRedirect();
    $url = ($this->inTenant)(fn () => IntegrationLog::query()->where('connection_id', $telegram->id)->value('url'));
    expect($url)->not->toContain('SECRET-BOT');

    Settings::set('integrations.circuit.failure_threshold', 2, Scope::platform(), 'tests');
    $this->post("/t/eye/integrations/{$api->id}/test");
    $this->post("/t/eye/integrations/{$api->id}/test");
    expect($api->fresh()->status)->toBe('error')->and($this->owner->notifications()->count())->toBe(1);
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'sendMessage') && str_contains((string) $r['text'], 'Lab system'));

    // Circuit open: no further request leaves.
    Http::fake(['down.example.test/*' => fn (): never => throw new RuntimeException('should not be called')]);
    $this->post("/t/eye/integrations/{$api->id}/test")->assertRedirect();

    $this->post('/t/eye/integrations', ['definition_key' => 'http', 'name' => 'Local', 'config' => ['base_url' => 'http://127.0.0.1:8080', 'auth' => 'none']]);
    $local = ($this->inTenant)(fn () => IntegrationConnection::query()->where('name', 'Local')->sole());
    expect(IntegrationLog::acrossTenants()->where('connection_id', $local->id)->count())->toBe(0);
});

it('keeps integrations to people allowed to manage them and to their own workspace', function (): void {
    $staff = User::factory()->memberOf($this->tenant)->create();
    $this->actingAs($staff)->get('/t/eye/integrations')->assertForbidden();

    $other = Tenant::factory()->create(['slug' => 'other']);
    $foreign = resolve(CurrentTenant::class)->runAs($other, fn () => IntegrationConnection::factory()->create());
    $this->actingAs($this->owner)->get("/t/eye/integrations/{$foreign->id}")->assertNotFound();

    $this->post("/webhooks/integrations/{$foreign->id}/wrong-secret")->assertNotFound();
});
