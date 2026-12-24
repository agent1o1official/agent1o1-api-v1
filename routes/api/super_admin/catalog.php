<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppBulkController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppCategoryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppMoveController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppNodeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppRevertController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\CatalogHealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\ConnectorController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\CustomNodeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\PlatformTemplateController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\TaxonomyController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\TemplateBulkController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\TemplatePublishController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Catalog
|--------------------------------------------------------------------------
|
| The catalog members browse: connectors, app categories and the nodes in
| them, the taxonomy, custom nodes and published templates.
|
*/

/** @var list<string> $full */
Route::prefix('catalog')->as('catalog.')->middleware([...$full, 'super-admin.can:catalog.manage'])->group(function (): void {
    Route::get('health', [CatalogHealthController::class, 'index'])->name('health');
    Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
    Route::patch('connectors/{connector}', [ConnectorController::class, 'update'])->whereUuid('connector')->name('connectors.update');
    Route::get('app-categories', [AppCategoryController::class, 'index'])->name('app-categories.index');
    Route::patch('app-categories/{category}', [AppCategoryController::class, 'update'])->whereUuid('category')->name('app-categories.update');
    Route::post('app-categories/bulk', [AppBulkController::class, 'store'])->name('app-categories.bulk');
    Route::get('app-categories/{category}', [AppController::class, 'show'])->whereUuid('category')->name('app-categories.show');
    Route::post('app-categories/{category}/move', [AppMoveController::class, 'store'])->whereUuid('category')->name('app-categories.move');
    Route::post('app-categories/{category}/history/{log}/revert', [AppRevertController::class, 'store'])->whereUuid(['category', 'log'])->name('app-categories.revert');
    Route::patch('app-categories/{category}/nodes/{type}', [AppNodeController::class, 'update'])->whereUuid('category')->where('type', '[A-Za-z0-9_.:-]+')->name('app-categories.nodes.update');
    Route::get('taxonomy', [TaxonomyController::class, 'index'])->name('taxonomy.index');
    Route::post('taxonomy/{kind}', [TaxonomyController::class, 'store'])->whereIn('kind', ['functions', 'vendors'])->name('taxonomy.store');
    Route::patch('taxonomy/{kind}/{id}', [TaxonomyController::class, 'update'])->whereIn('kind', ['functions', 'vendors'])->whereUuid('id')->name('taxonomy.update');
    Route::delete('taxonomy/{kind}/{id}', [TaxonomyController::class, 'destroy'])->whereIn('kind', ['functions', 'vendors'])->whereUuid('id')->name('taxonomy.destroy');
    Route::post('templates/bulk', [TemplateBulkController::class, 'store'])->name('templates.bulk');
    Route::get('custom-nodes', [CustomNodeController::class, 'index'])->name('custom-nodes.index');
    Route::patch('custom-nodes/{node}', [CustomNodeController::class, 'update'])->whereUuid('node')->name('custom-nodes.update');
    Route::get('templates', [PlatformTemplateController::class, 'index'])->name('templates.index');
    Route::patch('templates/{template}', [PlatformTemplateController::class, 'update'])->whereUuid('template')->name('templates.update');
    Route::delete('templates/{template}', [PlatformTemplateController::class, 'destroy'])->whereUuid('template')->name('templates.destroy');
    Route::post('templates/{template}/publish', [TemplatePublishController::class, 'store'])->whereUuid('template')->name('templates.publish');
});
