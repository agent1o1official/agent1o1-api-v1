<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Integrations\CustomNodeController;
use App\Http\Controllers\Api\Internal\V1\Integrations\NodeCatalogController;
use App\Http\Controllers\Api\Internal\V1\Integrations\NodeCategoryController;
use App\Http\Controllers\Api\Internal\V1\Integrations\NodeCategoryPinController;
use App\Http\Controllers\Api\Internal\V1\Integrations\NodeController;
use App\Http\Controllers\Api\Internal\V1\Integrations\NodeOptionsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Node Catalog
|--------------------------------------------------------------------------
|
| The node categories and global catalog the workflow editor reads.
|
*/

Route::middleware('auth:api')->group(function (): void {
    Route::get('node-categories', [NodeCategoryController::class, 'index'])->name('node-categories.index');
    Route::get('node-categories/{nodeCategory}', [NodeCategoryController::class, 'show'])->whereUuid('nodeCategory')->name('node-categories.show');
    Route::patch('node-categories/{nodeCategory}/pin', [NodeCategoryPinController::class, 'update'])->whereUuid('nodeCategory')->name('node-categories.pin');
    Route::get('nodes', [NodeCatalogController::class, 'index'])->name('nodes.global-catalog');
});

/*
|--------------------------------------------------------------------------
| Workspace Nodes
|--------------------------------------------------------------------------
|
| A workspace's nodes, its custom nodes, and the dynamic options a node's
| fields load. `custom` and `options` are declared before `{node}`.
|
*/

Route::prefix('workspaces/{workspace}/nodes')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('nodes.')->group(function (): void {
    Route::get('custom', [CustomNodeController::class, 'index'])->name('custom');
    Route::post('options', NodeOptionsController::class)->middleware('throttle:120,1')->name('options');
    Route::get('/', [NodeController::class, 'index'])->name('index');
    Route::post('/', [CustomNodeController::class, 'store'])->name('store');
    Route::get('{node}', [CustomNodeController::class, 'show'])->whereUuid('node')->name('show');
    Route::patch('{node}', [CustomNodeController::class, 'update'])->whereUuid('node')->name('update');
    Route::delete('{node}', [CustomNodeController::class, 'destroy'])->whereUuid('node')->name('destroy');
});
