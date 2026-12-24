<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Runtime\SessionContextController;
use App\Http\Controllers\Api\Internal\V1\Runtime\SessionController;
use App\Http\Controllers\Api\Internal\V1\Runtime\SubagentTaskController;
use App\Http\Controllers\Api\Internal\V1\Runtime\TurnCancellationController;
use App\Http\Controllers\Api\Internal\V1\Runtime\TurnController;
use App\Http\Controllers\Api\Internal\V1\Runtime\TurnStreamController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Runtime
|--------------------------------------------------------------------------
|
| The sessions and turns behind every conversation, whichever host runs
| it: reading them, catching up on a turn's stream, and cancelling.
|
*/

Route::prefix('workspaces/{workspace}/runtime')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('runtime.')->group(function (): void {
    Route::get('sessions/{session}', [SessionController::class, 'show'])->whereUuid('session')->name('sessions.show');
    Route::get('sessions/{session}/context', [SessionContextController::class, 'show'])->whereUuid('session')->name('sessions.context');
    Route::get('sessions/{session}/subagent-tasks', [SubagentTaskController::class, 'index'])->whereUuid('session')->name('sessions.subagent-tasks');
    Route::get('turns/{turn}', [TurnController::class, 'show'])->whereUuid('turn')->name('turns.show');
    Route::get('turns/{turn}/stream', TurnStreamController::class)->whereUuid('turn')->name('turns.stream');
    Route::post('turns/{turn}/cancel', [TurnCancellationController::class, 'store'])->whereUuid('turn')->name('turns.cancel');
});
