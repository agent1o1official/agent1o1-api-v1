<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Operations\OperationsBoardController;
use App\Http\Controllers\Api\SuperAdmin\V1\Operations\OperationsHistoryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Operations\OperationsSummaryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Operations\OperationsTaskController;
use App\Http\Controllers\Api\SuperAdmin\V1\Operations\TaskCompletionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Operations\TaskSnoozeController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\BackupController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\BackupDownloadController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\BackupSummaryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Backups and Operations
|--------------------------------------------------------------------------
|
| Database backups, and the operations checklist with its recurring tasks
| and automatic checks.
|
*/

/** @var list<string> $full */
Route::middleware($full)->group(function (): void {
    Route::prefix('backups')->as('backups.')->group(function (): void {
        Route::middleware('super-admin.can:backups.view')->group(function (): void {
            Route::get('summary', [BackupSummaryController::class, 'index'])->name('summary');
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::get('{backup}', [BackupController::class, 'show'])->whereUuid('backup')->name('show');
        });

        Route::post('/', [BackupController::class, 'store'])->middleware(['super-admin.can:backups.run', 'throttle:super-admin-sensitive'])->name('store');
        Route::post('{backup}/download-link', [BackupDownloadController::class, 'store'])->middleware(['super-admin.can:backups.download', 'throttle:super-admin-sensitive'])->whereUuid('backup')->name('download-link');
    });

    Route::prefix('operations')->as('operations.')->group(function (): void {
        Route::get('summary', [OperationsSummaryController::class, 'index'])->middleware('super-admin.can:operations.view')->name('summary');
        Route::get('history', [OperationsHistoryController::class, 'index'])->middleware('super-admin.can:operations.view')->name('history');
        Route::get('/', [OperationsBoardController::class, 'index'])->middleware('super-admin.can:operations.view')->name('index');

        Route::middleware('super-admin.can:operations.manage')->group(function (): void {
            Route::post('tasks/{task}/complete', [TaskCompletionController::class, 'store'])->whereUuid('task')->name('tasks.complete');
            Route::delete('tasks/{task}/complete', [TaskCompletionController::class, 'destroy'])->whereUuid('task')->name('tasks.reopen');
            Route::post('tasks/{task}/snooze', [TaskSnoozeController::class, 'store'])->whereUuid('task')->name('tasks.snooze');
        });

        Route::middleware('super-admin.can:operations.configure')->group(function (): void {
            Route::get('tasks', [OperationsTaskController::class, 'index'])->name('tasks.index');
            Route::post('tasks', [OperationsTaskController::class, 'store'])->name('tasks.store');
            Route::patch('tasks/{task}', [OperationsTaskController::class, 'update'])->whereUuid('task')->name('tasks.update');
            Route::delete('tasks/{task}', [OperationsTaskController::class, 'destroy'])->whereUuid('task')->name('tasks.destroy');
        });
    });
});
