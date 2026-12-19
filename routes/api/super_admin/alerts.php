<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Alerts\AlertDryRunController;
use App\Http\Controllers\Api\SuperAdmin\V1\Alerts\AlertEventController;
use App\Http\Controllers\Api\SuperAdmin\V1\Alerts\AlertRuleController;
use App\Http\Controllers\Api\SuperAdmin\V1\Alerts\AlertSummaryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Alerts\AlertTestController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Alerts
|--------------------------------------------------------------------------
|
| Alert rules and the events they raised: reading them, tuning and testing
| a rule, and acknowledging an event.
|
*/

/** @var list<string> $full */
Route::prefix('alerts')->as('alerts.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:alerts.view')->group(function (): void {
        Route::get('rules', [AlertRuleController::class, 'index'])->name('rules.index');
        Route::get('events', [AlertEventController::class, 'index'])->name('events.index');
        Route::get('events/{event}', [AlertEventController::class, 'show'])->whereUuid('event')->name('events.show');
        Route::get('summary', [AlertSummaryController::class, 'index'])->name('summary');
    });

    Route::middleware('super-admin.can:alerts.manage')->group(function (): void {
        Route::patch('rules/{rule}', [AlertRuleController::class, 'update'])->whereUuid('rule')->name('rules.update');
        Route::post('rules/{rule}/dry-run', [AlertDryRunController::class, 'store'])->whereUuid('rule')->name('rules.dry-run');
        Route::post('rules/{rule}/test', [AlertTestController::class, 'store'])->whereUuid('rule')->middleware('throttle:super-admin-sensitive')->name('rules.test');
        Route::patch('events/{event}', [AlertEventController::class, 'update'])->whereUuid('event')->name('events.update');
    });
});
