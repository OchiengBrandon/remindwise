<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Controllers\AcceptInvitationController;
use App\Domain\Identity\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/workspaces')->name('home');

Route::middleware(['auth:web'])->group(function (): void {
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/{slug}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
});

Route::get('invitations/{token}', [AcceptInvitationController::class, 'show'])->name('invitations.show');
Route::post('invitations/{token}', [AcceptInvitationController::class, 'accept'])
    ->middleware('throttle:10,1')
    ->name('invitations.accept');

require __DIR__.'/settings.php';
