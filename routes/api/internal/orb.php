<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Orb\ChatHistoryController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionAllowController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionDeclineController;
use App\Http\Controllers\Api\Internal\V1\Orb\DeliverySettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\HandoffHandBackController;
use App\Http\Controllers\Api\Internal\V1\Orb\HandoffReplyController;
use App\Http\Controllers\Api\Internal\V1\Orb\MemoryController;
use App\Http\Controllers\Api\Internal\V1\Orb\MemoryResetController;
use App\Http\Controllers\Api\Internal\V1\Orb\MessageController;
use App\Http\Controllers\Api\Internal\V1\Orb\OrbitController;
use App\Http\Controllers\Api\Internal\V1\Orb\PrivacySettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\RuleController;
use App\Http\Controllers\Api\Internal\V1\Orb\ScheduledTasksPauseController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskRunController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskStepController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadMessageController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/orb')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('orb.')->group(function (): void {
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:60,1')->name('messages.store');
    Route::get('threads', [ThreadController::class, 'index'])->name('threads.index');
    Route::post('threads', [ThreadController::class, 'store'])->name('threads.store');
    Route::patch('threads/{thread}', [ThreadController::class, 'update'])->whereUuid('thread')->name('threads.update');
    Route::delete('threads/{thread}', [ThreadController::class, 'destroy'])->whereUuid('thread')->name('threads.destroy');
    Route::get('threads/{thread}/messages', [ThreadMessageController::class, 'index'])->whereUuid('thread')->name('threads.messages');
    Route::apiResource('tasks', TaskController::class)->whereUuid('task');
    Route::post('tasks/{task}/steps', [TaskStepController::class, 'store'])->whereUuid('task')->name('tasks.steps.store');
    Route::patch('tasks/{task}/steps/{step}', [TaskStepController::class, 'update'])->whereUuid(['task', 'step'])->name('tasks.steps.update');
    Route::delete('tasks/{task}/steps/{step}', [TaskStepController::class, 'destroy'])->whereUuid(['task', 'step'])->name('tasks.steps.destroy');
    Route::post('tasks/{task}/runs', [TaskRunController::class, 'store'])->whereUuid('task')->middleware('throttle:20,1')->name('tasks.runs.store');
    Route::post('tasks/{task}/customer-replies', [HandoffReplyController::class, 'store'])->whereUuid('task')->middleware('throttle:60,1')->name('tasks.customer-replies');
    Route::post('tasks/{task}/hand-back', [HandoffHandBackController::class, 'store'])->whereUuid('task')->name('tasks.hand-back');
    Route::get('orbit', [OrbitController::class, 'index'])->name('orbit.index');
    Route::get('decisions', [DecisionController::class, 'index'])->name('decisions.index');
    Route::post('decisions/{approval}/allow', [DecisionAllowController::class, 'store'])->whereUuid('approval')->name('decisions.allow');
    Route::post('decisions/{approval}/decline', [DecisionDeclineController::class, 'store'])->whereUuid('approval')->name('decisions.decline');
    Route::apiResource('rules', RuleController::class)->except('show')->whereUuid('rule');
    Route::get('settings/delivery', [DeliverySettingsController::class, 'show'])->name('settings.delivery.show');
    Route::put('settings/delivery', [DeliverySettingsController::class, 'update'])->name('settings.delivery.update');
    Route::get('settings/privacy', [PrivacySettingsController::class, 'show'])->name('settings.privacy.show');
    Route::patch('settings/privacy', [PrivacySettingsController::class, 'update'])->name('settings.privacy.update');
    Route::delete('history', [ChatHistoryController::class, 'destroy'])->name('history.destroy');
    Route::get('memories', [MemoryController::class, 'index'])->name('memories.index');
    Route::delete('memories', [MemoryResetController::class, 'destroy'])->name('memories.reset');
    Route::delete('memories/{memory}', [MemoryController::class, 'destroy'])->whereUuid('memory')->name('memories.destroy');
    Route::post('schedules/pause', [ScheduledTasksPauseController::class, 'store'])->name('schedules.pause');
    Route::delete('schedules/pause', [ScheduledTasksPauseController::class, 'destroy'])->name('schedules.resume');
});
