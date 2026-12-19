<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Public\V1\Runs\NodeRunController;
use App\Http\Controllers\Api\Public\V1\Runs\RunCancellationController;
use App\Http\Controllers\Api\Public\V1\Runs\RunController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reading Runs
|--------------------------------------------------------------------------
|
| Runs and their steps. Needs the `runs:read` scope.
|
*/

Route::prefix('runs')->as('runs.')->middleware('api-key:runs:read')->group(function (): void {
    Route::get('/', [RunController::class, 'index'])->name('index');
    Route::get('{run}', [RunController::class, 'show'])->whereUuid('run')->name('show');
    Route::get('{run}/node-runs', [NodeRunController::class, 'index'])->whereUuid('run')->name('node-runs.index');
    Route::get('{run}/node-runs/{nodeRun}', [NodeRunController::class, 'show'])->whereUuid(['run', 'nodeRun'])->name('node-runs.show');
});

/*
|--------------------------------------------------------------------------
| Cancelling Runs
|--------------------------------------------------------------------------
|
| Cancelling a run counts as a write, so it needs the `workflows:write`
| scope.
|
*/

Route::middleware('api-key:workflows:write')->as('runs.')->group(function (): void {
    Route::post('runs/{run}/cancel', [RunCancellationController::class, 'store'])->whereUuid('run')->name('cancel');
});
