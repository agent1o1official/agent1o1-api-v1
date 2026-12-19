<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Skills\SkillController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillCopyController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillDraftController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillPublicationController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillReferenceController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillRepositoryAccessController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillScriptController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceExportController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceForkCompletionController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceForkController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourcePreviewController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceResolutionController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceSyncController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillSourceUpstreamController;
use App\Http\Middleware\LockSkillSource;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Skills
|--------------------------------------------------------------------------
|
| A workspace's skills, with their references and scripts.
| `LockSkillSource` refuses a change while the skill's repository is
| syncing.
|
*/

Route::prefix('workspaces/{workspace}/skills')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member', LockSkillSource::class])->as('skills.')->group(function (): void {
    Route::get('/', [SkillController::class, 'index'])->name('index');
    Route::post('/', [SkillController::class, 'store'])->name('store');
    Route::post('draft', SkillDraftController::class)->middleware('throttle:10,1')->name('draft');
    Route::post('{skill}/copy', [SkillCopyController::class, 'store'])->whereUuid('skill')->middleware('throttle:30,1')->name('copy');
    Route::post('{skill}/publish', [SkillPublicationController::class, 'store'])->whereUuid('skill')->middleware('throttle:10,1')->name('publish');
    Route::get('{skill}', [SkillController::class, 'show'])->whereUuid('skill')->name('show');
    Route::patch('{skill}', [SkillController::class, 'update'])->whereUuid('skill')->name('update');
    Route::delete('{skill}', [SkillController::class, 'destroy'])->whereUuid('skill')->name('destroy');

    Route::prefix('{skill}/references')->whereUuid('skill')->as('references.')->group(function (): void {
        Route::get('/', [SkillReferenceController::class, 'index'])->name('index');
        Route::post('/', [SkillReferenceController::class, 'store'])->name('store');
        Route::patch('{reference}', [SkillReferenceController::class, 'update'])->whereUuid('reference')->name('update');
        Route::delete('{reference}', [SkillReferenceController::class, 'destroy'])->whereUuid('reference')->name('destroy');
    });

    Route::prefix('{skill}/scripts')->whereUuid('skill')->as('scripts.')->group(function (): void {
        Route::get('/', [SkillScriptController::class, 'index'])->name('index');
        Route::post('/', [SkillScriptController::class, 'store'])->name('store');
        Route::patch('{script}', [SkillScriptController::class, 'update'])->whereUuid('script')->name('update');
        Route::delete('{script}', [SkillScriptController::class, 'destroy'])->whereUuid('script')->name('destroy');
    });
});

/*
|--------------------------------------------------------------------------
| Skill Sources
|--------------------------------------------------------------------------
|
| The repositories skills are synced from: connecting, previewing,
| forking, pulling upstream changes, exporting and syncing. Changes take
| the same sync lock as skills.
|
*/

Route::prefix('workspaces/{workspace}/skill-sources')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member', LockSkillSource::class])->as('skill-sources.')->group(function (): void {
    Route::get('/', [SkillSourceController::class, 'index'])->name('index');
    Route::post('access', [SkillRepositoryAccessController::class, 'store'])->middleware('throttle:20,1')->name('access');
    Route::post('preview', [SkillSourcePreviewController::class, 'store'])->middleware('throttle:20,1')->name('preview');
    Route::post('/', [SkillSourceController::class, 'store'])->middleware('throttle:30,1')->name('store');

    Route::prefix('{skillSource}')->whereUuid('skillSource')->group(function (): void {
        Route::post('fork', [SkillSourceForkController::class, 'store'])->middleware('throttle:10,1')->name('fork');
        Route::post('fork/complete', [SkillSourceForkCompletionController::class, 'store'])->middleware('throttle:30,1')->name('fork.complete');
        Route::delete('fork', [SkillSourceForkController::class, 'destroy'])->name('fork.cancel');
        Route::get('upstream', [SkillSourceUpstreamController::class, 'index'])->middleware('throttle:20,1')->name('upstream');
        Route::post('upstream', [SkillSourceUpstreamController::class, 'store'])->middleware('throttle:10,1')->name('upstream.apply');
        Route::patch('/', [SkillSourceController::class, 'update'])->name('update');
        Route::post('export', [SkillSourceExportController::class, 'store'])->middleware('throttle:30,1')->name('export');
        Route::post('resolve', [SkillSourceResolutionController::class, 'store'])->name('resolve');
        Route::post('sync', [SkillSourceSyncController::class, 'store'])->middleware('throttle:10,1')->name('sync');
        Route::delete('/', [SkillSourceController::class, 'destroy'])->name('destroy');
    });
});
