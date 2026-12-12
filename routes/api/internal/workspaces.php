<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Workspaces\CurrentWorkspaceController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->group(function (): void {
    Route::post('user/switch-workspace', [CurrentWorkspaceController::class, 'store'])->name('user.switch-workspace');

    Route::prefix('workspaces')->as('workspaces.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'index'])->name('index');
        Route::post('/', [WorkspaceController::class, 'store'])->name('store');

        Route::prefix('{workspace}')->whereUuid('workspace')->middleware('workspace.member')->scopeBindings()->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'show'])->name('show');
            Route::patch('/', [WorkspaceController::class, 'update'])->name('update');
            Route::delete('/', [WorkspaceController::class, 'destroy'])->name('destroy');
        });
    });
});
