<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Public\V1\Workflows\RunRetryController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowGraphController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowInterfaceController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowRunController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowValidationController;
use App\Http\Controllers\Api\Public\V1\Workflows\WorkflowVersionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Reading Workflows
|--------------------------------------------------------------------------
|
| Workflows, their graphs and their interfaces. Needs the `workflows:read`
| scope.
|
*/

Route::prefix('workflows')->as('workflows.')->middleware('api-key:workflows:read')->group(function (): void {
    Route::get('/', [WorkflowController::class, 'index'])->name('index');
    Route::get('{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow')->name('show');
    Route::get('{workflow}/graph', [WorkflowGraphController::class, 'show'])->whereUuid('workflow')->name('graph.show');
    Route::get('{workflow}/interface', [WorkflowInterfaceController::class, 'show'])->whereUuid('workflow')->name('interface');
});

/*
|--------------------------------------------------------------------------
| Changing Workflows
|--------------------------------------------------------------------------
|
| Creating, editing and deleting workflows, saving their graphs and
| versions. Needs the `workflows:write` scope.
|
*/

Route::prefix('workflows')->as('workflows.')->middleware('api-key:workflows:write')->group(function (): void {
    Route::post('/', [WorkflowController::class, 'store'])->name('store');
    Route::patch('{workflow}', [WorkflowController::class, 'update'])->whereUuid('workflow')->name('update');
    Route::delete('{workflow}', [WorkflowController::class, 'destroy'])->whereUuid('workflow')->name('destroy');
    Route::put('{workflow}/graph', [WorkflowGraphController::class, 'update'])->whereUuid('workflow')->name('graph.update');
    Route::post('{workflow}/graph/validate', [WorkflowValidationController::class, 'store'])->whereUuid('workflow')->name('graph.validate');
    Route::post('{workflow}/versions', [WorkflowVersionController::class, 'store'])->whereUuid('workflow')->name('versions.store');
});

/*
|--------------------------------------------------------------------------
| Starting Runs
|--------------------------------------------------------------------------
|
| Starting a workflow and retrying a run. Needs the `workflows:write`
| scope.
|
*/

Route::middleware('api-key:workflows:write')->as('runs.')->group(function (): void {
    Route::post('workflows/{workflow}/runs', [WorkflowRunController::class, 'store'])->whereUuid('workflow')->name('store');
    Route::post('runs/{run}/retry', [RunRetryController::class, 'store'])->whereUuid('run')->name('retry');
});
