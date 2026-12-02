<?php

declare(strict_types=1);

use App\Support\Runtime\LiveTransport;
use App\Support\Runtime\RuntimeMode;

it('maps each mode to its infrastructure', function (RuntimeMode $mode, string $queue, string $cache, LiveTransport $live, string $pdf, bool $workers): void {
    expect($mode->queueConnection())->toBe($queue)
        ->and($mode->cacheStore())->toBe($cache)
        ->and($mode->liveTransport())->toBe($live)
        ->and($mode->pdfDriver())->toBe($pdf)
        ->and($mode->hasLongRunningWorkers())->toBe($workers)
        ->and($mode->supportsCacheTags())->toBe($workers);
})->with([
    'vps' => [RuntimeMode::Vps, 'redis', 'redis', LiveTransport::Reverb, 'browsershot', true],
    'shared' => [RuntimeMode::Shared, 'database', 'database', LiveTransport::Polling, 'dompdf', false],
]);

it('reads the mode from config and falls back to shared for unknown values', function (): void {
    config(['remindwise.runtime_mode' => 'vps']);
    expect(RuntimeMode::current())->toBe(RuntimeMode::Vps);

    config(['remindwise.runtime_mode' => 'nonsense']);
    expect(RuntimeMode::current())->toBe(RuntimeMode::Shared);
});
