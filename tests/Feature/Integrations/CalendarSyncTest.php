<?php

declare(strict_types=1);

use App\Domain\Integrations\Jobs\RunIntegrationSync;
use App\Domain\Integrations\Models\IntegrationConnection;
use App\Domain\Integrations\Models\IntegrationLink;
use App\Domain\Records\Models\Person;
use App\Domain\Scheduling\Actions\ChangeAppointmentStatus;
use App\Domain\Scheduling\Actions\SaveAppointment;
use App\Domain\Scheduling\Models\Appointment;
use App\Domain\Scheduling\Support\StatusPipeline;
use App\Domain\Settings\Support\Scope;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use App\Support\Facades\Settings;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    Settings::set('integrations.http.retries', 0, Scope::platform(), 'tests');
    Settings::set('integrations.google.client_id', 'platform-google-app', Scope::platform(), 'tests');
    Settings::set('integrations.google.client_secret', 'platform-google-secret', Scope::platform(), 'tests');
    $this->tenant = Tenant::factory()->create(['slug' => 'eye', 'timezone' => 'Africa/Nairobi']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    $this->inTenant = fn (callable $fn): mixed => resolve(CurrentTenant::class)->runAs($this->tenant, $fn);
    $this->person = ($this->inTenant)(fn () => Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Wanjiru']));
});

it('signs in to Google with state and PKCE and stores the tokens encrypted', function (): void {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.access', 'refresh_token' => '1//refresh', 'expires_in' => 3600, 'scope' => 'calendar'])]);

    $response = $this->actingAs($this->owner)->post('/t/eye/integrations', ['definition_key' => 'google_calendar', 'name' => 'Front desk calendar', 'config' => ['calendar_id' => 'primary']]);
    $location = $response->headers->get('X-Inertia-Location') ?? $response->headers->get('Location');
    expect($location)->toStartWith('https://accounts.google.com/o/oauth2/v2/auth?');
    parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
    expect($query)->toHaveKeys(['state', 'code_challenge'])->and($query['code_challenge_method'])->toBe('S256')->and($query['client_id'])->toBe('platform-google-app');

    // Wrong state is refused; the right one completes.
    $this->get('/integrations/oauth/google_calendar/callback?state=forged&code=abc')->assertForbidden();
    $this->get('/integrations/oauth/google_calendar/callback?state='.$query['state'].'&code=auth-code')->assertRedirect();

    $connection = ($this->inTenant)(fn () => IntegrationConnection::query()->sole());
    expect($connection->status)->toBe('connected')->and($connection->oauth_tokens['refresh_token'])->toBe('1//refresh');
    Http::assertSent(fn (Request $r): bool => $r->url() === 'https://oauth2.googleapis.com/token' && $r['code'] === 'auth-code' && strlen((string) $r['code_verifier']) >= 43);
    expect(DB::table('integration_connections')->value('oauth_tokens'))->not->toContain('ya29.access');
});

it('sends bookings to Google Calendar and applies changes made there', function (): void {
    $items = [];
    Http::fake(function (Request $r) use (&$items) {
        return match (true) {
            $r->method() === 'GET' => Http::response(['items' => $items]),
            $r->method() === 'DELETE' => Http::response('', 204),
            default => Http::response(['id' => 'evt-1', 'etag' => '"1"']),
        };
    });
    $connection = ($this->inTenant)(fn () => IntegrationConnection::factory()->create([
        'definition_key' => 'google_calendar', 'name' => 'Calendar', 'credentials' => [],
        'config' => ['calendar_id' => 'primary', 'direction' => 'two_way', 'conflict' => 'calendar_wins', 'details' => 'minimal'],
        'oauth_tokens' => ['access_token' => 'ya29.ok', 'refresh_token' => 'r', 'expires_at' => now()->addHour()->getTimestamp()],
    ]));

    $appointment = ($this->inTenant)(fn () => resolve(SaveAppointment::class)->handle(['person_id' => $this->person->id, 'starts_at' => '2026-12-10T09:00:00+03:00', 'duration_minutes' => 30]));
    expect($appointment->fresh()->starts_at->toIso8601String())->toBe('2026-12-10T06:00:00+00:00');
    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST' && $r['extendedProperties']['private']['remindwise_id'] === $appointment->id
        && $r['start']['dateTime'] === '2026-12-10T09:00:00+03:00' && $r['start']['timeZone'] === 'Africa/Nairobi' && ! str_contains((string) $r['summary'], 'Wanjiru'));
    expect(IntegrationLink::acrossTenants()->where('local_id', $appointment->id)->value('remote_id'))->toBe('evt-1');

    // Moved in Google -> appointment moved (calendar wins).
    $items = [[
        'id' => 'evt-1', 'etag' => '"3"', 'status' => 'confirmed',
        'start' => ['dateTime' => '2026-12-10T11:00:00+03:00'], 'end' => ['dateTime' => '2026-12-10T11:45:00+03:00'],
        'extendedProperties' => ['private' => ['remindwise_id' => $appointment->id]],
    ]];
    dispatch_sync(new RunIntegrationSync($connection->id, 'pull'));
    $moved = $appointment->fresh();
    expect($moved->starts_at->toIso8601String())->toBe('2026-12-10T08:00:00+00:00')->and($moved->ends_at->toIso8601String())->toBe('2026-12-10T08:45:00+00:00');

    // Deleted in Google -> appointment cancelled.
    $items = [['id' => 'evt-1', 'status' => 'cancelled', 'extendedProperties' => ['private' => ['remindwise_id' => $appointment->id]]]];
    dispatch_sync(new RunIntegrationSync($connection->id, 'pull'));
    expect(StatusPipeline::stageOf($appointment->fresh()->status))->toBe('cancelled');
});

it('puts the booked time back when the clinic wins conflicts, and deletes the event on cancel', function (): void {
    $items = [];
    Http::fake(function (Request $r) use (&$items) {
        return match (true) {
            $r->method() === 'GET' => Http::response(['items' => $items]),
            $r->method() === 'DELETE' => Http::response('', 204),
            default => Http::response(['id' => 'evt-9', 'etag' => '"6"']),
        };
    });
    [$connection, $appointment] = ($this->inTenant)(function (): array {
        $connection = IntegrationConnection::factory()->create([
            'definition_key' => 'google_calendar', 'name' => 'Calendar', 'credentials' => [],
            'config' => ['calendar_id' => 'primary', 'direction' => 'two_way', 'conflict' => 'remindwise_wins'],
            'oauth_tokens' => ['access_token' => 'ya29.ok', 'refresh_token' => 'r', 'expires_at' => now()->addHour()->getTimestamp()],
        ]);
        $appointment = Appointment::factory()->create(['person_id' => $this->person->id, 'starts_at' => '2026-12-11 06:00:00', 'ends_at' => '2026-12-11 06:30:00']);
        IntegrationLink::factory()->create(['connection_id' => $connection->id, 'local_id' => $appointment->id, 'remote_id' => 'evt-9']);

        return [$connection, $appointment];
    });

    $items = [[
        'id' => 'evt-9', 'status' => 'confirmed', 'start' => ['dateTime' => '2026-12-11T15:00:00+03:00'], 'end' => ['dateTime' => '2026-12-11T15:30:00+03:00'],
        'extendedProperties' => ['private' => ['remindwise_id' => $appointment->id]],
    ]];
    dispatch_sync(new RunIntegrationSync($connection->id, 'pull'));
    expect($appointment->fresh()->starts_at->format('H:i'))->toBe('06:00');
    Http::assertSent(fn (Request $r): bool => $r->method() === 'PATCH' && $r['start']['dateTime'] === '2026-12-11T09:00:00+03:00');

    ($this->inTenant)(fn () => resolve(ChangeAppointmentStatus::class)->handle($appointment->fresh(), (string) StatusPipeline::firstOf('cancelled'), 'Patient called'));
    Http::assertSent(fn (Request $r): bool => $r->method() === 'DELETE' && str_ends_with($r->url(), '/events/evt-9'));
    expect(IntegrationLink::acrossTenants()->count())->toBe(0);
});

it('verifies calendar push notifications before queuing a pull', function (): void {
    $connection = ($this->inTenant)(fn () => IntegrationConnection::factory()->create(['definition_key' => 'outlook_calendar', 'name' => 'Outlook']));
    $url = "/webhooks/integrations/{$connection->id}/{$connection->webhook_secret}";

    $this->post($url.'?validationToken=abc%20123')->assertOk()->assertSee('abc 123');
    $this->postJson($url, ['value' => [['clientState' => 'forged']]])->assertForbidden();

    $google = ($this->inTenant)(fn () => IntegrationConnection::factory()->create(['definition_key' => 'google_calendar', 'name' => 'Google']));
    $this->post("/webhooks/integrations/{$google->id}/{$google->webhook_secret}", [], ['X-Goog-Channel-Token' => 'forged'])->assertForbidden();
});
