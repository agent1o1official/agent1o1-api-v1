<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Public\V1\Agents\AgentActionController;
use App\Http\Controllers\Api\Public\V1\Agents\AgentActionDecisionController;
use App\Http\Controllers\Api\Public\V1\Agents\AgentController;
use App\Http\Controllers\Api\Public\V1\Agents\AgentSessionController;
use App\Http\Controllers\Api\Public\V1\Agents\AgentSessionMessageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Agents
|--------------------------------------------------------------------------
|
| Listing agents and talking to them over the API: sessions, messages, and
| deciding on the actions they wait on. Needs the `agents:invoke` scope.
|
*/

Route::prefix('agents')->as('agents.')->middleware('api-key:agents:invoke')->group(function (): void {
    Route::get('/', [AgentController::class, 'index'])->name('index');
    Route::get('{agent}', [AgentController::class, 'show'])->whereUuid('agent')->name('show');
    Route::post('{agent}/sessions', [AgentSessionController::class, 'store'])->whereUuid('agent')->name('sessions.store');
    Route::get('{agent}/sessions/{session}', [AgentSessionController::class, 'show'])->whereUuid(['agent', 'session'])->name('sessions.show');
    Route::post('{agent}/sessions/{session}/messages', [AgentSessionMessageController::class, 'store'])->whereUuid(['agent', 'session'])->name('sessions.messages.store');
    Route::get('{agent}/sessions/{session}/actions', [AgentActionController::class, 'index'])->whereUuid(['agent', 'session'])->name('sessions.actions.index');
    Route::post('{agent}/sessions/{session}/actions/decisions', [AgentActionDecisionController::class, 'store'])->whereUuid(['agent', 'session'])->name('sessions.actions.decide');
});
