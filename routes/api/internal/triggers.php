<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerEventController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerEventReplayController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerPresetController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerRunController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerSampleController;
use App\Http\Controllers\Api\Internal\V1\Triggers\TriggerTokenController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Trigger Presets
|--------------------------------------------------------------------------
|
| The ready-made triggers the editor offers.
|
*/

Route::get('catalog/trigger-presets', [TriggerPresetController::class, 'index'])->middleware('auth:api')->name('catalog.trigger-presets');

/*
|--------------------------------------------------------------------------
| Triggers
|--------------------------------------------------------------------------
|
| A workspace's triggers: running one now, rotating its webhook token,
| sample data, and its event history with replays.
|
*/

Route::prefix('workspaces/{workspace}/triggers')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('triggers.')->group(function (): void {
    Route::get('/', [TriggerController::class, 'index'])->name('index');
    Route::post('/', [TriggerController::class, 'store'])->name('store');
    Route::patch('{trigger}', [TriggerController::class, 'update'])->whereUuid('trigger')->name('update');
    Route::delete('{trigger}', [TriggerController::class, 'destroy'])->whereUuid('trigger')->name('destroy');
    Route::post('{trigger}/run', [TriggerRunController::class, 'store'])->whereUuid('trigger')->name('run');
    Route::post('{trigger}/rotate-token', [TriggerTokenController::class, 'store'])->whereUuid('trigger')->name('rotate-token');
    Route::get('{trigger}/sample', [TriggerSampleController::class, 'show'])->whereUuid('trigger')->name('sample');
    Route::get('{trigger}/events', [TriggerEventController::class, 'index'])->whereUuid('trigger')->name('events.index');
    Route::post('{trigger}/events/{event}/replay', [TriggerEventReplayController::class, 'store'])->whereUuid(['trigger', 'event'])->name('events.replay');
});
