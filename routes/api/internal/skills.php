<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Skills\SkillController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillDraftController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillReferenceController;
use App\Http\Controllers\Api\Internal\V1\Skills\SkillScriptController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/skills')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('skills.')->group(function (): void {
    Route::get('/', [SkillController::class, 'index'])->name('index');
    Route::post('/', [SkillController::class, 'store'])->name('store');
    Route::post('draft', SkillDraftController::class)->middleware('throttle:10,1')->name('draft');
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
