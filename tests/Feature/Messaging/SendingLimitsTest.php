<?php

declare(strict_types=1);

use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Drivers\OnfonDriver;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Messaging\Support\ProviderBalance;
use App\Domain\Messaging\Support\SmsDispatcher;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Models\User;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->owner = User::factory()->memberOf($this->tenant, owner: true)->create();
    $this->provider = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => ChannelProvider::factory()->create([
        'driver_key' => 'onfon', 'name' => 'Onfon', 'default_sender_id' => 'EYECLINIC', 'is_default' => true,
        'credentials' => ['api_key' => 'k', 'client_id' => 'c', 'access_key' => 'a'],
        'config' => [...(new OnfonDriver(resolve(Factory::class)))->defaultConfig(), 'batch_size' => 100],
    ]));
});

/** Onfon as it behaves for an account limited to 20 numbers per request. */
function fakeOnfonWithLimit(int $limit, string $credits = 'KSh1500.0000'): void
{
    Http::fake(function (Request $request) use ($limit, $credits) {
        if (str_ends_with($request->url(), '/Balance') || str_contains($request->url(), '/Balance?')) {
            return Http::response(['ErrorCode' => 0, 'Data' => [['Credits' => $credits]]]);
        }
        $numbers = array_column($request['MessageParameters'], 'Number');
        if (count($numbers) > $limit) {
            return Http::response(['ErrorCode' => 500, 'ErrorDescription' => 'null', 'Data' => [[
                'MessageErrorCode' => '429', 'MessageErrorDescription' => "Max Number of Messages under message_parameters is set to {$limit}",
                'MobileNumber' => '', 'MessageId' => '', 'Custom' => '',
            ]]], 500);
        }

        return Http::response(['ErrorCode' => 0, 'Data' => array_map(fn (string $n): array => ['MessageErrorCode' => 0, 'MobileNumber' => $n, 'MessageId' => 'id-'.$n], $numbers)]);
    });
}

it('splits a send into batches the provider accepts and keeps that batch size', function (): void {
    fakeOnfonWithLimit(20);
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->count(45)->create(['provider_id' => $this->provider->id]));

    expect(resolve(SmsDispatcher::class)->run())->toBe(45)
        ->and(Message::acrossTenants()->where('status', 'submitted')->count())->toBe(45)
        ->and($this->provider->fresh()->config['batch_size'])->toBe(20);

    $sends = Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/SendBulkSMS'));
    // One refused request of 45, then 20 + 20 + 5.
    expect($sends->map(fn (array $pair): int => count($pair[0]['MessageParameters']))->all())->toBe([45, 20, 20, 5]);
});

it('ships Onfon with a batch size of 20', function (): void {
    expect((new OnfonDriver(resolve(Factory::class)))->defaultConfig()['batch_size'])->toBe(20);
});

it('retries every failed message from the log, and only this workspace\'s', function (): void {
    [$failed, $delivered] = resolve(CurrentTenant::class)->runAs($this->tenant, fn (): array => [
        Message::factory()->count(3)->create(['status' => 'failed', 'last_error_code' => 'onfon_500', 'scheduled_for' => now()->subHour()]),
        Message::factory()->create(['status' => 'delivered']),
    ]);
    $other = Tenant::factory()->create(['slug' => 'other']);
    $foreign = resolve(CurrentTenant::class)->runAs($other, fn () => Message::factory()->create(['status' => 'failed']));
    fakeOnfonWithLimit(20);

    $this->actingAs($this->owner)->get('/t/eye/sms/outbox')->assertInertia(fn ($page) => $page->where('failed_total', 3));
    $this->post('/t/eye/sms/outbox/retry-failed')->assertRedirect();

    foreach ($failed as $message) {
        expect($message->fresh()->status)->toBe('submitted')->and($message->fresh()->last_error_code)->toBeNull();
    }
    expect($delivered->fresh()->status)->toBe('delivered')
        ->and($foreign->fresh()->status)->toBe('failed')
        ->and(MessageEvent::acrossTenants()->where('type', 'retry')->count())->toBe(3);
});

it('retries only the failed messages of the filtered category', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        Message::factory()->create(['status' => 'failed', 'category' => 'reminder']);
        Message::factory()->create(['status' => 'failed', 'category' => 'marketing']);
    });
    fakeOnfonWithLimit(20);

    $this->actingAs($this->owner)->post('/t/eye/sms/outbox/retry-failed', ['category' => 'reminder'])->assertRedirect();

    expect(Message::acrossTenants()->where('category', 'marketing')->sole()->status)->toBe('failed')
        ->and(Message::acrossTenants()->where('category', 'reminder')->sole()->status)->toBe('submitted');
});

it('does not let users without send permission retry messages', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->create(['status' => 'failed']));
    $member = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($member)->post('/t/eye/sms/outbox/retry-failed')->assertForbidden();
    expect(Message::acrossTenants()->sole()->status)->toBe('failed');
});

it('updates the balance after a send and tells open screens', function (): void {
    fakeOnfonWithLimit(20, 'KSh980.5000');
    $stamps = resolve(LiveStamps::class);
    $before = $stamps->stamps($this->tenant->id, 1, ['balance'])['balance'] ?? null;
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->create(['provider_id' => $this->provider->id]));

    resolve(SmsDispatcher::class)->run();
    $stamps->flush();

    expect($this->provider->fresh()->last_balance['amount'])->toBe('980.50')
        ->and($stamps->stamps($this->tenant->id, 1, ['balance'])['balance'] ?? null)->not->toBe($before);
});

it('refreshes an old balance while the dashboard is open, but not on every check', function (): void {
    fakeOnfonWithLimit(20, 'KSh700.0000');
    $this->provider->forceFill(['health_checked_at' => now()->subMinutes(5), 'last_balance' => ['amount' => '900.00']])->save();

    $this->actingAs($this->owner)->getJson('/t/eye/live?channels=balance')->assertOk();
    expect($this->provider->fresh()->last_balance['amount'])->toBe('700.00');

    Cache::flush();
    $this->getJson('/t/eye/live?channels=balance')->assertOk();
    $balanceCalls = Http::recorded(fn (Request $r): bool => str_contains($r->url(), '/Balance'))->count();
    expect($balanceCalls)->toBe(1);
});

it('keeps the balance check quiet for inactive providers', function (): void {
    Http::fake();
    $this->provider->forceFill(['is_active' => false])->save();

    resolve(ProviderBalance::class)->refresh($this->provider, force: true);

    Http::assertNothingSent();
});

it('shows accepted messages as sent when the provider cannot send delivery reports', function (): void {
    fakeOnfonWithLimit(20);
    $waiting = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->create(['status' => 'submitted', 'provider_id' => $this->provider->id, 'submitted_at' => now()->subHour()]));

    $this->actingAs($this->owner)->get('/t/eye/sms/providers')->assertInertia(fn ($page) => $page->where('providers.0.awaiting_reports', 1)->where('providers.0.waits_for_reports', true));
    $this->put("/t/eye/sms/providers/{$this->provider->id}/delivery-reports", ['enabled' => false])->assertRedirect();

    expect($waiting->fresh()->status)->toBe('sent')->and($this->provider->fresh()->waitsForDeliveryReports())->toBeFalse();
    $this->get('/t/eye/sms/providers')->assertInertia(fn ($page) => $page->where('providers.0.awaiting_reports', 0));

    $next = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->create(['provider_id' => $this->provider->id]));
    resolve(SmsDispatcher::class)->run();
    expect($next->fresh()->status)->toBe('sent');
});

it('sends the delivery report URL with each message when a callback field is configured', function (): void {
    fakeOnfonWithLimit(20);
    $this->provider->update(['config' => [...$this->provider->config, 'callback_url_field' => 'CallbackUrl']]);
    resolve(CurrentTenant::class)->runAs($this->tenant, fn () => Message::factory()->create(['provider_id' => $this->provider->id]));

    resolve(SmsDispatcher::class)->run();

    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/SendBulkSMS') && $r['CallbackUrl'] === $this->provider->fresh()->deliveryReportUrl());
});

it('only lets provider managers change delivery report waiting', function (): void {
    $member = User::factory()->memberOf($this->tenant)->create();

    $this->actingAs($member)->put("/t/eye/sms/providers/{$this->provider->id}/delivery-reports", ['enabled' => false])->assertForbidden();
    expect($this->provider->fresh()->waitsForDeliveryReports())->toBeTrue();
});

it('shows the same failed count on the chip and the retry button, over all time', function (): void {
    resolve(CurrentTenant::class)->runAs($this->tenant, function (): void {
        Message::factory()->count(2)->create(['status' => 'failed', 'created_at' => now()->subDays(3)]);
        Message::factory()->create(['status' => 'failed']);
        Message::factory()->create(['status' => 'rejected']);
    });

    $this->actingAs($this->owner)->get('/t/eye/sms/outbox')->assertInertia(fn ($page) => $page
        ->where('counts.failed', 3)->where('failed_total', 3)->where('counts.rejected', 1));
});
