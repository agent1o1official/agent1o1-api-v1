<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Artifacts\ArtifactController;
use App\Http\Controllers\Api\Internal\V1\Artifacts\ArtifactDownloadController;
use App\Http\Controllers\Api\Internal\V1\Artifacts\ArtifactPreviewController;
use App\Http\Controllers\Api\Internal\V1\Artifacts\ArtifactShareController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Artifact Preview
|--------------------------------------------------------------------------
|
| Shows a version in the browser from a short-lived signed link,
| sandboxed so an uploaded or generated HTML page can't run scripts as
| this site.
|
*/

Route::get('artifacts/{artifact}/preview', [ArtifactPreviewController::class, 'show'])->whereUuid('artifact')->middleware('throttle:page-reads')->name('artifacts.preview');

/*
|--------------------------------------------------------------------------
| Artifacts
|--------------------------------------------------------------------------
|
| Files agents exported and members uploaded to a workspace: listing,
| uploading, editing, downloading and sharing them.
|
*/

Route::prefix('workspaces/{workspace}/artifacts')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('artifacts.')->group(function (): void {
    Route::get('/', [ArtifactController::class, 'index'])->name('index');
    Route::post('/', [ArtifactController::class, 'store'])->name('store');
    Route::get('{artifact}', [ArtifactController::class, 'show'])->whereUuid('artifact')->name('show');
    Route::patch('{artifact}', [ArtifactController::class, 'update'])->whereUuid('artifact')->name('update');
    Route::delete('{artifact}', [ArtifactController::class, 'destroy'])->whereUuid('artifact')->name('destroy');
    Route::get('{artifact}/download', [ArtifactDownloadController::class, 'show'])->whereUuid('artifact')->name('download');
    Route::post('{artifact}/shares', [ArtifactShareController::class, 'store'])->whereUuid('artifact')->name('shares.store');
    Route::delete('{artifact}/shares/{member}', [ArtifactShareController::class, 'destroy'])->whereUuid(['artifact', 'member'])->name('shares.destroy');
});
