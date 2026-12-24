<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Templates\AgentTemplateController;
use App\Http\Controllers\Api\Internal\V1\Templates\GettingStartedController;
use App\Http\Controllers\Api\Internal\V1\Templates\HomeOverviewController;
use App\Http\Controllers\Api\Internal\V1\Templates\PageTemplateController;
use App\Http\Controllers\Api\Internal\V1\Templates\TemplateCollectionController;
use App\Http\Controllers\Api\Internal\V1\Templates\TemplateCollectionItemController;
use App\Http\Controllers\Api\Internal\V1\Templates\TemplateCollectionUseController;
use App\Http\Controllers\Api\Internal\V1\Templates\TemplateController;
use App\Http\Controllers\Api\Internal\V1\Templates\TemplateUseController;
use App\Http\Controllers\Api\Internal\V1\Templates\WorkflowTemplateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Dashboard and Templates
|--------------------------------------------------------------------------
|
| The workspace dashboard and getting-started list, templates made from
| workflows, agents and pages, and template collections.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('templates.')->group(function (): void {
    Route::get('dashboard', [HomeOverviewController::class, 'show'])->name('dashboard.overview');
    Route::get('dashboard/getting-started', [GettingStartedController::class, 'show'])->name('getting-started.show');
    Route::delete('dashboard/getting-started', [GettingStartedController::class, 'destroy'])->name('getting-started.dismiss');
    Route::get('templates', [TemplateController::class, 'index'])->name('index');
    Route::post('templates', [TemplateController::class, 'store'])->name('store');
    Route::get('templates/{template}', [TemplateController::class, 'show'])->whereUuid('template')->name('show');
    Route::patch('templates/{template}', [TemplateController::class, 'update'])->whereUuid('template')->name('update');
    Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereUuid('template')->name('destroy');
    Route::post('templates/{template}/use', [TemplateUseController::class, 'store'])->whereUuid('template')->name('use');
    Route::post('workflows/{workflow}/template', [WorkflowTemplateController::class, 'store'])->whereUuid('workflow')->name('from-workflow');
    Route::post('agents/{agent}/template', [AgentTemplateController::class, 'store'])->whereUuid('agent')->name('from-agent');
    Route::post('pages/{page}/template', [PageTemplateController::class, 'store'])->whereUuid('page')->name('from-page');
    Route::get('template-collections', [TemplateCollectionController::class, 'index'])->name('collections.index');
    Route::post('template-collections', [TemplateCollectionController::class, 'store'])->name('collections.store');
    Route::get('template-collections/{collection}', [TemplateCollectionController::class, 'show'])->whereUuid('collection')->name('collections.show');
    Route::patch('template-collections/{collection}', [TemplateCollectionController::class, 'update'])->whereUuid('collection')->name('collections.update');
    Route::delete('template-collections/{collection}', [TemplateCollectionController::class, 'destroy'])->whereUuid('collection')->name('collections.destroy');
    Route::post('template-collections/{collection}/items', [TemplateCollectionItemController::class, 'store'])->whereUuid('collection')->name('collections.items.store');
    Route::put('template-collections/{collection}/items', [TemplateCollectionItemController::class, 'update'])->whereUuid('collection')->name('collections.items.reorder');
    Route::delete('template-collections/{collection}/items/{item}', [TemplateCollectionItemController::class, 'destroy'])->whereUuid(['collection', 'item'])->name('collections.items.destroy');
    Route::post('template-collections/{collection}/use', [TemplateCollectionUseController::class, 'store'])->whereUuid('collection')->name('collections.use');
});
