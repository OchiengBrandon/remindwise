<?php

declare(strict_types=1);

use App\Domain\Messaging\Actions\QueueMessage;
use App\Domain\Messaging\Drivers\OnfonDriver;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Support\SegmentCalculator;
use App\Domain\Messaging\Support\SmsDispatcher;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use Database\Seeders\Core\CoreSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    config(['queue.default' => 'sync']);
    $this->tenant = Tenant::factory()->create(['slug' => 'eye']);
    $this->provider = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => ChannelProvider::factory()->create([
        'driver_key' => 'onfon', 'name' => 'Onfon', 'default_sender_id' => 'EYECLINIC',
        'credentials' => ['api_key' => 'k', 'client_id' => 'c', 'access_key' => 'a'], 'config' => (new OnfonDriver(resolve(Factory::class)))->defaultConfig(),
    ]));
});

it('sends through Onfon, records the message id and applies the delivery report', function (): void {
    Http::fake(['api.onfonmedia.co.ke/v1/sms/SendBulkSMS' => Http::response(['ErrorCode' => 0, 'ErrorDescription' => 'Success', 'Data' => [['MessageErrorCode' => 0, 'MobileNumber' => '254712345678', 'MessageId' => 'abc-123']]])]);

    $message = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(QueueMessage::class)->handle(['to' => '0712345678', 'body' => 'Hello', 'category' => 'transactional', 'source_type' => 'manual']));

    $message = $message->fresh();
    expect($message->status)->toBe('submitted')->and($message->provider_message_id)->toBe('abc-123');
    Http::assertSent(fn ($r): bool => str_ends_with($r->url(), '/SendBulkSMS') && $r['SenderId'] === 'EYECLINIC' && $r['MessageParameters'][0]['Number'] === '254712345678' && $r->header('AccessKey') === ['a']);

    $this->get("/webhooks/sms/dlr/{$this->provider->id}/wrong?messageId=abc-123&status=DELIVRD")->assertNotFound();
    $this->get("/webhooks/sms/dlr/{$this->provider->id}/{$this->provider->dlr_secret}?messageId=abc-123&status=DELIVRD&errorCode=000")->assertOk();
    expect($message->fresh()->status)->toBe('delivered');
});

it('retries transport failures and fails permanent rejections', function (): void {
    Http::fake(['*' => Http::response(['ErrorCode' => 7, 'ErrorDescription' => 'Invalid sender'])]);
    $message = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(QueueMessage::class)->handle(['to' => '0712345678', 'body' => 'Hello', 'category' => 'transactional', 'source_type' => 'manual']));
    expect($message->fresh())->status->toBe('failed')->last_error_code->toBe('onfon_7');
});

it('retries when Onfon is down', function (): void {
    Http::fake(['*' => Http::response('down', 503)]);
    $second = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(QueueMessage::class)->handle(['to' => '0712345679', 'body' => 'Hi', 'category' => 'transactional', 'source_type' => 'manual']));
    expect($second->fresh())->status->toBe('queued')->attempts->toBe(1);
});

it('parses Onfon balances and counts segments', function (): void {
    expect(OnfonDriver::parseCredits('KSh7578560.8000'))->toBe('7578560.80')
        ->and(SegmentCalculator::analyse(str_repeat('a', 160))['segments'])->toBe(1)
        ->and(SegmentCalculator::analyse(str_repeat('a', 161))['segments'])->toBe(2)
        ->and(SegmentCalculator::analyse(str_repeat('€', 81))['segments'])->toBe(2)
        ->and(SegmentCalculator::analyse('Habari 😊')['encoding'])->toBe('UCS2');
});

it('holds reminders during quiet hours', function (): void {
    $this->travelTo(now()->setTimezone('Africa/Nairobi')->setTime(22, 0)->utc());
    Http::fake();
    $message = resolve(CurrentTenant::class)->runAs($this->tenant, fn () => resolve(QueueMessage::class)->handle(['to' => '0712345678', 'body' => 'Reminder', 'category' => 'reminder', 'source_type' => 'manual']));

    expect($message->status)->toBe('scheduled')->and($message->scheduled_for->setTimezone('Africa/Nairobi')->format('H:i'))->toBe('07:00');
    Http::assertNothingSent();
    expect(resolve(SmsDispatcher::class)->run())->toBe(0);
});
