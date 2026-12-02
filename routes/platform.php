<?php

declare(strict_types=1);

use App\Domain\Audit\Http\Controllers\PlatformAuditController;
use App\Domain\Ops\Http\Controllers\ChangelogController;
use App\Domain\Ops\Http\Controllers\FailedJobController;
use App\Domain\Ops\Http\Controllers\SystemHealthController;
use App\Domain\Platform\Http\Controllers\ImpersonationController;
use App\Domain\Platform\Http\Controllers\PlanController;
use App\Domain\Platform\Http\Controllers\PlatformAuthController;
use App\Domain\Platform\Http\Controllers\PlatformProfileController;
use App\Domain\Platform\Http\Controllers\PlatformTenantController;
use App\Domain\Platform\Http\Controllers\PlatformUserController;
use App\Domain\Settings\Http\Controllers\PlatformSettingsController;
use Illuminate\Support\Facades\Route;

/*
| Platform (operator) area — guard `platform`, prefix /platform, names platform.*.
*/

Route::middleware('guest:platform')->group(function (): void {
    Route::get('login', [PlatformAuthController::class, 'create'])->name('login');
    Route::post('login', [PlatformAuthController::class, 'store'])->middleware('throttle:20,1')->name('login.store');
    Route::get('two-factor', [PlatformAuthController::class, 'challenge'])->name('two-factor');
    Route::post('two-factor', [PlatformAuthController::class, 'verify'])->middleware('throttle:20,1')->name('two-factor.verify');
});

Route::middleware('auth:platform')->group(function (): void {
    Route::post('logout', [PlatformAuthController::class, 'destroy'])->name('logout');
    Route::redirect('/', '/platform/tenants')->name('home');

    Route::get('profile', [PlatformProfileController::class, 'edit'])->name('profile');
    Route::get('whats-new', ChangelogController::class)->name('changelog');
    Route::put('profile/password', [PlatformProfileController::class, 'password'])->name('profile.password');
    Route::post('profile/two-factor', [PlatformProfileController::class, 'enableTwoFactor'])->name('profile.two-factor.enable');
    Route::post('profile/two-factor/confirm', [PlatformProfileController::class, 'confirmTwoFactor'])->name('profile.two-factor.confirm');
    Route::delete('profile/two-factor', [PlatformProfileController::class, 'disableTwoFactor'])->name('profile.two-factor.disable');
    Route::post('profile/two-factor/recovery-codes', [PlatformProfileController::class, 'recoveryCodes'])->name('profile.two-factor.recovery-codes');

    Route::middleware('platform.can:platform.tenants.view')->get('tenants', [PlatformTenantController::class, 'index'])->name('tenants.index');
    Route::middleware('platform.can:platform.tenants.manage')->group(function (): void {
        Route::post('tenants', [PlatformTenantController::class, 'store'])->name('tenants.store');
        Route::put('tenants/{tenant}/status', [PlatformTenantController::class, 'status'])->name('tenants.status');
    });
    Route::middleware('platform.can:platform.impersonate')->group(function (): void {
        Route::get('tenants/{tenant}/members', [ImpersonationController::class, 'members'])->name('tenants.members');
        Route::post('tenants/{tenant}/impersonate', [ImpersonationController::class, 'start'])->name('tenants.impersonate');
    });
    Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');

    Route::middleware('platform.can:platform.tenants.plan')->put('tenants/{tenant}/plan', [PlatformTenantController::class, 'plan'])->name('tenants.plan');

    Route::middleware('platform.can:platform.plans.manage')->group(function (): void {
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
    });

    Route::middleware('platform.can:platform.audit.view')->get('audit', [PlatformAuditController::class, 'index'])->name('audit.index');

    Route::middleware('platform.can:platform.health.view')->get('system', SystemHealthController::class)->name('system.index');
    Route::middleware('platform.can:platform.health.manage')->group(function (): void {
        Route::post('system/failed-jobs/retry-all', [FailedJobController::class, 'retryAll'])->name('system.failed-jobs.retry-all');
        Route::post('system/failed-jobs/{uuid}/retry', [FailedJobController::class, 'retry'])->whereUuid('uuid')->name('system.failed-jobs.retry');
        Route::delete('system/failed-jobs/{uuid}', [FailedJobController::class, 'destroy'])->whereUuid('uuid')->name('system.failed-jobs.destroy');
        Route::delete('system/failed-jobs', [FailedJobController::class, 'flush'])->name('system.failed-jobs.flush');
    });

    Route::middleware('platform.can:platform.settings.manage')->group(function (): void {
        Route::get('settings', [PlatformSettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [PlatformSettingsController::class, 'update'])->name('settings.update');
    });

    Route::middleware('platform.can:platform.users.manage')->group(function (): void {
        Route::get('operators', [PlatformUserController::class, 'index'])->name('operators.index');
        Route::post('operators', [PlatformUserController::class, 'store'])->name('operators.store');
        Route::put('operators/{operator}', [PlatformUserController::class, 'update'])->name('operators.update');
    });
});
