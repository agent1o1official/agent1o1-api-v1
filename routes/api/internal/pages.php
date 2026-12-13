<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Pages\PageController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageDuplicateController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageLinkController;
use App\Http\Controllers\Api\Internal\V1\Pages\PagePublicationController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageSectionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVariantController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVariantPromotionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVersionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVersionRestoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('pages.')->group(function (): void {
    Route::apiResource('pages', PageController::class)->whereUuid('page')->names(['index' => 'index', 'store' => 'store', 'show' => 'show', 'update' => 'update', 'destroy' => 'destroy']);
    Route::post('pages/{page}/publication', [PagePublicationController::class, 'store'])->whereUuid('page')->name('publish');
    Route::delete('pages/{page}/publication', [PagePublicationController::class, 'destroy'])->whereUuid('page')->name('unpublish');
    Route::post('pages/{page}/duplicate', [PageDuplicateController::class, 'store'])->whereUuid('page')->name('duplicate');
    Route::post('pages/{page}/link', [PageLinkController::class, 'store'])->whereUuid('page')->name('link.rotate');
    Route::post('pages/{page}/variant', [PageVariantController::class, 'store'])->whereUuid('page')->name('variant.store');
    Route::delete('pages/{page}/variant', [PageVariantController::class, 'destroy'])->whereUuid('page')->name('variant.destroy');
    Route::post('pages/{page}/variant/promote', [PageVariantPromotionController::class, 'store'])->whereUuid('page')->name('variant.promote');
    Route::get('pages/{page}/versions', [PageVersionController::class, 'index'])->whereUuid('page')->name('versions.index');
    Route::post('pages/{page}/versions', [PageVersionController::class, 'store'])->whereUuid('page')->name('versions.store');
    Route::get('pages/{page}/versions/{version}', [PageVersionController::class, 'show'])->whereUuid('page')->whereNumber('version')->name('versions.show');
    Route::post('pages/{page}/versions/{version}/restore', [PageVersionRestoreController::class, 'store'])->whereUuid('page')->whereNumber('version')->name('versions.restore');
    Route::get('page-sections', [PageSectionController::class, 'index'])->name('sections.index');
    Route::post('page-sections', [PageSectionController::class, 'store'])->name('sections.store');
    Route::patch('page-sections/{section}', [PageSectionController::class, 'update'])->whereUuid('section')->name('sections.update');
    Route::delete('page-sections/{section}', [PageSectionController::class, 'destroy'])->whereUuid('section')->name('sections.destroy');
});
