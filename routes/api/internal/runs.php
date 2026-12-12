<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Runs\NodeRunController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunCancellationController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunCostController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('runs.')->group(function (): void {
    Route::get('runs', [RunController::class, 'index'])->name('index');
    Route::get('runs/{run}', [RunController::class, 'show'])->whereUuid('run')->name('show');
    Route::get('runs/{run}/cost', RunCostController::class)->whereUuid('run')->name('cost');
    Route::post('runs/{run}/cancel', [RunCancellationController::class, 'store'])->whereUuid('run')->name('cancel');
    Route::get('runs/{run}/node-runs', [NodeRunController::class, 'index'])->whereUuid('run')->name('node-runs.index');
    Route::get('runs/{run}/node-runs/{nodeRun}', [NodeRunController::class, 'show'])->whereUuid(['run', 'nodeRun'])->name('node-runs.show');
});
