<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobRetryController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\HealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\HealthHistoryController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\QueueController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\SchedulerController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\StuckWorkController;
use Illuminate\Support\Facades\Route;

/** @var list<string> $full */
Route::prefix('system')->as('system.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:system.view')->group(function (): void {
        Route::get('health', [HealthController::class, 'index'])->name('health');
        Route::get('health/history', [HealthHistoryController::class, 'index'])->name('health.history');
        Route::get('queues', [QueueController::class, 'index'])->name('queues');
        Route::get('scheduler', [SchedulerController::class, 'index'])->name('scheduler');
        Route::get('stuck', [StuckWorkController::class, 'index'])->name('stuck');
        Route::get('failed-jobs', [FailedJobController::class, 'index'])->name('failed-jobs.index');
        Route::get('failed-jobs/{uuid}', [FailedJobController::class, 'show'])->whereUuid('uuid')->name('failed-jobs.show');
    });

    Route::middleware(['super-admin.can:system.manage', 'throttle:super-admin-sensitive'])->group(function (): void {
        Route::post('failed-jobs/retry', [FailedJobRetryController::class, 'store'])->name('failed-jobs.retry-all');
        Route::post('failed-jobs/{uuid}/retry', [FailedJobController::class, 'update'])->whereUuid('uuid')->name('failed-jobs.retry');
        Route::delete('failed-jobs/{uuid}', [FailedJobController::class, 'destroy'])->whereUuid('uuid')->name('failed-jobs.destroy');
    });
});
