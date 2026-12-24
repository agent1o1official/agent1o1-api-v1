<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Runs\NodeRunController;
use App\Http\Controllers\Api\Internal\V1\Runs\PublicRunShareController;
use App\Http\Controllers\Api\Internal\V1\Runs\PublicRunShareMetaController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunApprovalDecisionController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunCancellationController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunCostController;
use App\Http\Controllers\Api\Internal\V1\Runs\RunShareController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Runs
|--------------------------------------------------------------------------
|
| A workspace's workflow runs: their steps, cost, cancelling, approval
| decisions and share links.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('runs.')->group(function (): void {
    Route::get('runs', [RunController::class, 'index'])->name('index');
    Route::get('runs/{run}', [RunController::class, 'show'])->whereUuid('run')->name('show');
    Route::get('runs/{run}/cost', RunCostController::class)->whereUuid('run')->name('cost');
    Route::post('runs/{run}/cancel', [RunCancellationController::class, 'store'])->whereUuid('run')->name('cancel');
    Route::post('runs/{run}/approvals/{approval}/decide', [RunApprovalDecisionController::class, 'store'])->whereUuid(['run', 'approval'])->name('approvals.decide');
    Route::get('runs/{run}/share', [RunShareController::class, 'show'])->whereUuid('run')->name('share.show');
    Route::put('runs/{run}/share', [RunShareController::class, 'update'])->whereUuid('run')->name('share.update');
    Route::delete('runs/{run}/share', [RunShareController::class, 'destroy'])->whereUuid('run')->name('share.destroy');
    Route::get('runs/{run}/node-runs', [NodeRunController::class, 'index'])->whereUuid('run')->name('node-runs.index');
    Route::get('runs/{run}/node-runs/{nodeRun}', [NodeRunController::class, 'show'])->whereUuid(['run', 'nodeRun'])->name('node-runs.show');
});

/*
|--------------------------------------------------------------------------
| Shared Runs
|--------------------------------------------------------------------------
|
| A run shared by link, opened by its `{token}` without a sign-in.
|
*/

Route::prefix('s/{token}')->middleware('throttle:page-reads')->as('run-shares.')->group(function (): void {
    Route::get('/', [PublicRunShareController::class, 'show'])->name('show');
    Route::get('meta', [PublicRunShareMetaController::class, 'show'])->name('meta');
});
