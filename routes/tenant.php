<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Controllers\RoleController;
use Illuminate\Support\Facades\Route;

/*
| Tenant application routes. Registered under /t/{tenant} with web, auth, tenant and
| tenant.member middleware (bootstrap/app.php). Subdomains and custom domains reach the same
| routes through IdentifyTenantFromHost.
*/

Route::inertia('dashboard', 'dashboard')->name('dashboard');

Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
Route::get('roles/create', [RoleController::class, 'create'])->name('roles.create');
Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
Route::put('roles/matrix', [RoleController::class, 'matrix'])->name('roles.matrix');
Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
Route::post('roles/{role}/duplicate', [RoleController::class, 'duplicate'])->name('roles.duplicate');
Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
