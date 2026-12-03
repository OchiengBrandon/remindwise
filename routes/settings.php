<?php

declare(strict_types=1);

use App\Http\Controllers\Settings\BrowserSessionController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function (): void {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function (): void {

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::delete('settings/sessions', [BrowserSessionController::class, 'destroyOthers'])
        ->middleware('throttle:6,1')
        ->name('browser-sessions.destroy-others');
    Route::delete('settings/trusted-devices', [BrowserSessionController::class, 'forgetAllDevices'])->name('trusted-devices.destroy-all');
    Route::delete('settings/trusted-devices/{device}', [BrowserSessionController::class, 'forgetDevice'])->name('trusted-devices.destroy');
    Route::delete('settings/sessions/{session}', [BrowserSessionController::class, 'destroy'])
        ->name('browser-sessions.destroy');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::get('.well-known/passkey-endpoints', fn () => response()->json([
    'enroll' => route('security.edit'),
    'manage' => route('security.edit'),
]))->name('well-known.passkeys');
