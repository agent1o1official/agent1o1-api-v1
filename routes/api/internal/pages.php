<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Pages\PageCommentController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageCopyController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageDuplicateController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageEventController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageGenerationApplyController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageGenerationController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageInsightsController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageLinkController;
use App\Http\Controllers\Api\Internal\V1\Pages\PagePublicationController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageSectionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageSubmissionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageSubmissionExportController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVariantController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVariantPromotionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVersionController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageVersionRestoreController;
use App\Http\Controllers\Api\Internal\V1\Pages\PageViewController;
use App\Http\Controllers\Pages\PublicPageController;
use App\Http\Controllers\Pages\PublicPageEventController;
use App\Http\Controllers\Pages\PublicPageMetaController;
use App\Http\Controllers\Pages\PublicPageSubmissionController;
use App\Http\Controllers\Pages\PublicPageUnlockController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages
|--------------------------------------------------------------------------
|
| A workspace's pages: publishing, versions, variants, insights,
| submissions, comments, AI generations and reusable sections.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('pages.')->group(function (): void {
    Route::apiResource('pages', PageController::class)->whereUuid('page')->names(['index' => 'index', 'store' => 'store', 'show' => 'show', 'update' => 'update', 'destroy' => 'destroy']);
    Route::post('pages/{page}/publication', [PagePublicationController::class, 'store'])->whereUuid('page')->name('publish');
    Route::delete('pages/{page}/publication', [PagePublicationController::class, 'destroy'])->whereUuid('page')->name('unpublish');
    Route::post('pages/{page}/duplicate', [PageDuplicateController::class, 'store'])->whereUuid('page')->name('duplicate');
    Route::post('pages/{page}/clone', [PageCopyController::class, 'store'])->whereUuid('page')->name('clone');
    Route::post('pages/{page}/link', [PageLinkController::class, 'store'])->whereUuid('page')->name('link.rotate');
    Route::post('pages/{page}/variant', [PageVariantController::class, 'store'])->whereUuid('page')->name('variant.store');
    Route::delete('pages/{page}/variant', [PageVariantController::class, 'destroy'])->whereUuid('page')->name('variant.destroy');
    Route::post('pages/{page}/variant/promote', [PageVariantPromotionController::class, 'store'])->whereUuid('page')->name('variant.promote');
    Route::get('pages/{page}/versions', [PageVersionController::class, 'index'])->whereUuid('page')->name('versions.index');
    Route::post('pages/{page}/versions', [PageVersionController::class, 'store'])->whereUuid('page')->name('versions.store');
    Route::get('pages/{page}/versions/{version}', [PageVersionController::class, 'show'])->whereUuid('page')->whereNumber('version')->name('versions.show');
    Route::post('pages/{page}/versions/{version}/restore', [PageVersionRestoreController::class, 'store'])->whereUuid('page')->whereNumber('version')->name('versions.restore');
    Route::get('pages/{page}/view', [PageViewController::class, 'show'])->whereUuid('page')->name('view');
    Route::post('pages/{page}/events', [PageEventController::class, 'store'])->whereUuid('page')->middleware('throttle:120,1')->name('events');
    Route::get('pages/{page}/insights', [PageInsightsController::class, 'show'])->whereUuid('page')->name('insights');
    Route::get('pages/{page}/submissions/export', [PageSubmissionExportController::class, 'index'])->whereUuid('page')->name('submissions.export');
    Route::get('pages/{page}/submissions', [PageSubmissionController::class, 'index'])->whereUuid('page')->name('submissions.index');
    Route::post('pages/{page}/submissions', [PageSubmissionController::class, 'store'])->whereUuid('page')->middleware('throttle:60,1')->name('submissions.store');
    Route::get('pages/{page}/submissions/{submission}', [PageSubmissionController::class, 'show'])->whereUuid(['page', 'submission'])->name('submissions.show');
    Route::get('pages/{page}/comments', [PageCommentController::class, 'index'])->whereUuid('page')->name('comments.index');
    Route::post('pages/{page}/comments', [PageCommentController::class, 'store'])->whereUuid('page')->name('comments.store');
    Route::patch('pages/{page}/comments/{comment}', [PageCommentController::class, 'update'])->whereUuid(['page', 'comment'])->name('comments.update');
    Route::delete('pages/{page}/comments/{comment}', [PageCommentController::class, 'destroy'])->whereUuid(['page', 'comment'])->name('comments.destroy');
    Route::post('pages/{page}/generations', [PageGenerationController::class, 'store'])->whereUuid('page')->middleware('throttle:10,1')->name('generations.store');
    Route::get('pages/{page}/generations/{generation}', [PageGenerationController::class, 'show'])->whereUuid(['page', 'generation'])->name('generations.show');
    Route::post('pages/{page}/generations/{generation}/apply', [PageGenerationApplyController::class, 'store'])->whereUuid(['page', 'generation'])->name('generations.apply');
    Route::get('page-sections', [PageSectionController::class, 'index'])->name('sections.index');
    Route::post('page-sections', [PageSectionController::class, 'store'])->name('sections.store');
    Route::patch('page-sections/{section}', [PageSectionController::class, 'update'])->whereUuid('section')->name('sections.update');
    Route::delete('page-sections/{section}', [PageSectionController::class, 'destroy'])->whereUuid('section')->name('sections.destroy');
});

/*
|--------------------------------------------------------------------------
| Public Pages
|--------------------------------------------------------------------------
|
| A published page, opened by its `{token}` without a sign-in: viewing,
| unlocking, events and form submissions.
|
*/

Route::prefix('p/{token}')->where(['token' => '[A-Za-z0-9]{16,48}'])->as('public-pages.')->group(function (): void {
    Route::get('/', [PublicPageController::class, 'show'])->middleware('throttle:page-reads')->name('show');
    Route::get('meta', [PublicPageMetaController::class, 'show'])->middleware('throttle:page-reads')->name('meta');
    Route::post('events', [PublicPageEventController::class, 'store'])->middleware('throttle:page-reads')->name('events');
    Route::post('unlock', [PublicPageUnlockController::class, 'store'])->middleware('throttle:page-unlock')->name('unlock');
    Route::post('submissions', [PublicPageSubmissionController::class, 'store'])->middleware('throttle:page-submissions')->name('submissions.store');
    Route::get('submissions/{submission}', [PublicPageSubmissionController::class, 'show'])->middleware('throttle:page-reads')->name('submissions.show');
});
