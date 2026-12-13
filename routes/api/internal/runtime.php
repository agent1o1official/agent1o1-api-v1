<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Runtime\SessionController;
use App\Http\Controllers\Api\Internal\V1\Runtime\TurnCancellationController;
use App\Http\Controllers\Api\Internal\V1\Runtime\TurnController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/runtime')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('runtime.')->group(function (): void {
    Route::get('sessions/{session}', [SessionController::class, 'show'])->whereUuid('session')->name('sessions.show');
    Route::get('turns/{turn}', [TurnController::class, 'show'])->whereUuid('turn')->name('turns.show');
    Route::post('turns/{turn}/cancel', [TurnCancellationController::class, 'store'])->whereUuid('turn')->name('turns.cancel');
});
