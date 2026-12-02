<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Controllers\AcceptInvitationController;
use App\Domain\Identity\Http\Controllers\PreferenceController;
use App\Domain\Identity\Http\Controllers\SessionKeepaliveController;
use App\Domain\Identity\Http\Controllers\WorkspaceController;
use App\Domain\Ops\Http\Controllers\ChangelogController;
use App\Domain\Ops\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/workspaces')->name('home');

Route::middleware(['auth:web'])->group(function (): void {
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/{slug}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    Route::put('preferences/locale', [PreferenceController::class, 'locale'])->name('preferences.locale');
    Route::get('whats-new', ChangelogController::class)->name('changelog');
});

// Session keep-alive for the expiry warning: touching the session extends it for whichever guard is signed in.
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
