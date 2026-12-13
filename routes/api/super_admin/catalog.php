<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\AppCategoryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\CatalogHealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\ConnectorController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\CustomNodeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\PlatformTemplateController;
use App\Http\Controllers\Api\SuperAdmin\V1\Catalog\TemplatePublishController;
use Illuminate\Support\Facades\Route;

/** @var list<string> $full */
Route::prefix('catalog')->as('catalog.')->middleware([...$full, 'super-admin.can:catalog.manage'])->group(function (): void {
    Route::get('health', [CatalogHealthController::class, 'index'])->name('health');
    Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
    Route::patch('connectors/{connector}', [ConnectorController::class, 'update'])->whereUuid('connector')->name('connectors.update');
    Route::get('app-categories', [AppCategoryController::class, 'index'])->name('app-categories.index');
    Route::patch('app-categories/{category}', [AppCategoryController::class, 'update'])->whereUuid('category')->name('app-categories.update');
    Route::get('custom-nodes', [CustomNodeController::class, 'index'])->name('custom-nodes.index');
    Route::patch('custom-nodes/{node}', [CustomNodeController::class, 'update'])->whereUuid('node')->name('custom-nodes.update');
    Route::get('templates', [PlatformTemplateController::class, 'index'])->name('templates.index');
    Route::patch('templates/{template}', [PlatformTemplateController::class, 'update'])->whereUuid('template')->name('templates.update');
    Route::delete('templates/{template}', [PlatformTemplateController::class, 'destroy'])->whereUuid('template')->name('templates.destroy');
    Route::post('templates/{template}/publish', [TemplatePublishController::class, 'store'])->whereUuid('template')->name('templates.publish');
});
