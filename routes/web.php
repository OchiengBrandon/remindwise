<?php

declare(strict_types=1);

use App\Domain\Identity\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/workspaces')->name('home');

Route::middleware(['auth'])->group(function (): void {
    Route::get('workspaces', [WorkspaceController::class, 'index'])->name('workspaces.index');
    Route::post('workspaces/{slug}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
});

require __DIR__.'/settings.php';
