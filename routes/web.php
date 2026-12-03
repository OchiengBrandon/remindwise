<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Controllers\AcceptInvitationController;
use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Identity\Http\Controllers\SessionKeepaliveController;
use App\Domain\Identity\Http\Controllers\SmsCodeController;
use App\Domain\Identity\Http\Controllers\WorkspaceController;
use App\Domain\Integrations\Http\Controllers\OAuthCallbackController;
use App\Domain\Ops\Http\Controllers\ChangelogController;
use App\Domain\Ops\Http\Controllers\HealthController;
use App\Domain\Ops\Http\Controllers\PwaController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/workspaces')->name('home');

// Offline fallback for the installable app, in the visitor's language (the worker keeps a copy).
Route::get('offline', [PwaController::class, 'offline'])->name('pwa.offline');

Route::middleware(['auth:web'])->group(function (): void {
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/{slug}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    Route::put('preferences/locale', [PreferenceController::class, 'locale'])->name('preferences.locale');
    Route::get('whats-new', ChangelogController::class)->name('changelog');
    Route::get('integrations/oauth/{definition}/callback', OAuthCallbackController::class)->name('integrations.oauth.callback');
});

// Session keep-alive for the expiry warning: touching the session extends it for whichever guard is signed in.
Route::middleware(['auth:web'])->prefix('sign-in/code')->name('sms-code.')->group(function (): void {
    Route::get('/', [SmsCodeController::class, 'show'])->name('show');
    Route::post('/', [SmsCodeController::class, 'verify'])->middleware('throttle:10,1')->name('verify');
    Route::post('phone', [SmsCodeController::class, 'phone'])->middleware('throttle:5,1')->name('phone');
    Route::delete('phone', [SmsCodeController::class, 'changePhone'])->name('phone.change');
    Route::post('resend', [SmsCodeController::class, 'resend'])->middleware('throttle:5,1')->name('resend');
});

Route::get('session/keepalive', SessionKeepaliveController::class)->middleware('throttle:30,1')->name('session.keepalive');

// Full health report (spec 20 §4): operators by session, monitors/deploys by bearer token.
Route::get('health', HealthController::class)->middleware('throttle:60,1')->name('health');

Route::get('invitations/{token}', [AcceptInvitationController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}', [AcceptInvitationController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('invitations.accept');

// Component gallery (spec 23) — only where config allows (local/staging), 404 elsewhere.
Route::get('dev/components', function () {
    abort_unless(app()->environment(config()->array('remindwise.dev_gallery_environments')), 404);

    return inertia('dev/components');
})->name('dev.components');

require __DIR__.'/settings.php';
