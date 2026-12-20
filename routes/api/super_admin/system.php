<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelBetaWorkspaceController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelHealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelInterestController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelListingController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelPlanController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ChannelSettingController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobFlushController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobRetryController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\FailedJobSummaryController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\HealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\HealthHistoryController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\HorizonController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\NotificationHealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\QueueController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\SchedulerController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\ServiceController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\StuckWorkController;
use App\Http\Controllers\Api\SuperAdmin\V1\System\WorkerRestartController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| System
|--------------------------------------------------------------------------
|
| System health, queues and failed jobs, scheduled tasks, maintenance
| windows and settings. Changes are throttled.
|
*/

/** @var list<string> $full */
Route::prefix('system')->as('system.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:system.view')->group(function (): void {
        Route::get('health', [HealthController::class, 'index'])->name('health');
        Route::get('health/history', [HealthHistoryController::class, 'index'])->name('health.history');
        Route::get('queues', [QueueController::class, 'index'])->name('queues');
        Route::get('scheduler', [SchedulerController::class, 'index'])->name('scheduler');
        Route::get('stuck', [StuckWorkController::class, 'index'])->name('stuck');
        Route::get('services', [ServiceController::class, 'index'])->name('services');
        Route::get('horizon', [HorizonController::class, 'index'])->name('horizon');
        Route::get('notifications', [NotificationHealthController::class, 'index'])->name('notifications');
        Route::get('channels', [ChannelHealthController::class, 'index'])->name('channels');
        Route::get('channel-settings', [ChannelSettingController::class, 'index'])->name('channel-settings.index');
        Route::get('channel-settings/{channel}', [ChannelSettingController::class, 'show'])->where('channel', '[a-z]+')->name('channel-settings.show');
        Route::get('channel-settings/{channel}/beta-workspaces', [ChannelBetaWorkspaceController::class, 'index'])->where('channel', '[a-z]+')->name('channel-settings.beta.index');
        Route::get('channel-settings/{channel}/interests', [ChannelInterestController::class, 'index'])->where('channel', '[a-z]+')->name('channel-settings.interests.index');
        Route::get('failed-jobs/summary', [FailedJobSummaryController::class, 'index'])->name('failed-jobs.summary');
        Route::get('failed-jobs', [FailedJobController::class, 'index'])->name('failed-jobs.index');
        Route::get('failed-jobs/{uuid}', [FailedJobController::class, 'show'])->whereUuid('uuid')->name('failed-jobs.show');
    });

    Route::middleware(['super-admin.can:system.manage', 'throttle:super-admin-sensitive'])->group(function (): void {
        Route::post('failed-jobs/retry', [FailedJobRetryController::class, 'store'])->name('failed-jobs.retry-all');
        Route::post('failed-jobs/flush', [FailedJobFlushController::class, 'store'])->name('failed-jobs.flush');
        Route::post('maintenance/horizon/pause', [HorizonController::class, 'store'])->name('horizon.pause');
        Route::post('maintenance/horizon/continue', [HorizonController::class, 'destroy'])->name('horizon.continue');
        Route::post('maintenance/workers/restart', [WorkerRestartController::class, 'store'])->name('workers.restart');
        Route::patch('channel-settings/{channel}/listing', [ChannelListingController::class, 'update'])->where('channel', '[a-z]+')->name('channel-settings.listing');
        Route::patch('channel-settings/{channel}/plan', [ChannelPlanController::class, 'update'])->where('channel', '[a-z]+')->name('channel-settings.plan');
        Route::patch('channel-settings/{channel}', [ChannelSettingController::class, 'update'])->where('channel', '[a-z]+')->name('channel-settings.update');
        Route::post('channel-settings/{channel}/beta-workspaces', [ChannelBetaWorkspaceController::class, 'store'])->where('channel', '[a-z]+')->name('channel-settings.beta.store');
        Route::delete('channel-settings/{channel}/beta-workspaces/{workspace}', [ChannelBetaWorkspaceController::class, 'destroy'])->where('channel', '[a-z]+')->whereUuid('workspace')->name('channel-settings.beta.destroy');
        Route::post('channel-settings/{channel}/interests/notify', [ChannelInterestController::class, 'store'])->where('channel', '[a-z]+')->name('channel-settings.interests.notify');
        Route::post('failed-jobs/{uuid}/retry', [FailedJobController::class, 'update'])->whereUuid('uuid')->name('failed-jobs.retry');
        Route::delete('failed-jobs/{uuid}', [FailedJobController::class, 'destroy'])->whereUuid('uuid')->name('failed-jobs.destroy');
    });
});
