<?php

declare(strict_types=1);

use App\Domain\Integrations\Http\Controllers\IntegrationWebhookController;
use App\Domain\Messaging\Http\Controllers\DeliveryReportController;
use App\Domain\Messaging\Http\Controllers\InboundController;
use App\Domain\Ops\Http\Controllers\OpsHookController;
use App\Domain\Ops\Http\Controllers\PwaController;
use App\Domain\Ops\Http\Middleware\VerifyDeployToken;
use Illuminate\Support\Facades\Route;

/*
| Stateless machine routes (no session, no CSRF): deploy hook and OPcache reset for cPanel deploys,
| and the public-storage fallback for hosts that forbid symlinks (spec 24 §4, §5, §8).
*/

Route::prefix('_ops')->middleware([VerifyDeployToken::class, 'throttle:10,1'])->group(function (): void {
    Route::post('deploy', [OpsHookController::class, 'deploy'])->name('ops.deploy');
    Route::post('rollback', [OpsHookController::class, 'rollback'])->name('ops.rollback');
    Route::post('opcache-reset', [OpsHookController::class, 'opcacheReset'])->name('ops.opcache-reset');
});

// Installable app: web manifest and service worker (served at the root so it controls every page).
Route::get('manifest.webmanifest', [PwaController::class, 'manifest'])->middleware('throttle:120,1')->name('pwa.manifest');
Route::get('sw.js', [PwaController::class, 'serviceWorker'])->middleware('throttle:120,1')->name('pwa.worker');

// Only reached when the web server finds no real file under public/storage.
Route::get('storage/{path}', [OpsHookController::class, 'storage'])->where('path', '.*')->name('storage.fallback');

// SMS delivery reports (spec 06 §4): per-provider secret in the path, answered immediately.
Route::match(['get', 'post'], 'webhooks/sms/dlr/{provider}/{secret}', DeliveryReportController::class)
    ->middleware('throttle:600,1')->name('webhooks.sms.dlr');

// Inbound SMS (opt-out / opt-in keywords), same per-provider secret.
Route::match(['get', 'post'], 'webhooks/sms/inbound/{provider}/{secret}', InboundController::class)
    ->middleware('throttle:600,1')->name('webhooks.sms.inbound');

// Callbacks from external systems to an integration connection (spec 13 §3), per-connection secret.
Route::match(['get', 'post'], 'webhooks/integrations/{connection}/{secret}', IntegrationWebhookController::class)
    ->middleware('throttle:600,1')->name('webhooks.integrations');
