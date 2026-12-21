<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Orb\AppController;
use App\Http\Controllers\Api\Internal\V1\Orb\BrandController;
use App\Http\Controllers\Api\Internal\V1\Orb\ChatHistoryController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionAllowController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionController;
use App\Http\Controllers\Api\Internal\V1\Orb\DecisionDeclineController;
use App\Http\Controllers\Api\Internal\V1\Orb\DeliverySettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\HandoffHandBackController;
use App\Http\Controllers\Api\Internal\V1\Orb\HandoffReplyController;
use App\Http\Controllers\Api\Internal\V1\Orb\InboxController;
use App\Http\Controllers\Api\Internal\V1\Orb\InboxLabelController;
use App\Http\Controllers\Api\Internal\V1\Orb\InboxSuggestionController;
use App\Http\Controllers\Api\Internal\V1\Orb\InstructionsSettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\MeetingController;
use App\Http\Controllers\Api\Internal\V1\Orb\MemoryController;
use App\Http\Controllers\Api\Internal\V1\Orb\MemoryResetController;
use App\Http\Controllers\Api\Internal\V1\Orb\MessageController;
use App\Http\Controllers\Api\Internal\V1\Orb\MessageFeedbackController;
use App\Http\Controllers\Api\Internal\V1\Orb\ModelSettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\OrbDataController;
use App\Http\Controllers\Api\Internal\V1\Orb\OrbitController;
use App\Http\Controllers\Api\Internal\V1\Orb\PrivacySettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\ProactiveSettingsController;
use App\Http\Controllers\Api\Internal\V1\Orb\ReplyWatchController;
use App\Http\Controllers\Api\Internal\V1\Orb\RuleController;
use App\Http\Controllers\Api\Internal\V1\Orb\RuleToolController;
use App\Http\Controllers\Api\Internal\V1\Orb\ScheduledTasksPauseController;
use App\Http\Controllers\Api\Internal\V1\Orb\StyleController;
use App\Http\Controllers\Api\Internal\V1\Orb\StyleRestoreController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskRunController;
use App\Http\Controllers\Api\Internal\V1\Orb\TaskStepController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadController;
use App\Http\Controllers\Api\Internal\V1\Orb\ThreadMessageController;
use App\Http\Controllers\Api\Internal\V1\Orb\TranscriptionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| App Config
|--------------------------------------------------------------------------
|
| The brand the frontend shows, read before anyone signs in.
|
*/

Route::get('app-config', [BrandController::class, 'show'])->middleware('throttle:page-reads')->name('app-config');

/*
|--------------------------------------------------------------------------
| Orb
|--------------------------------------------------------------------------
|
| A member's own Orb: messages and threads, tasks and handoffs, decisions,
| rules, settings, styles, meetings, inbox sorting, reply watches,
| memories and schedules.
|
*/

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
    Route::get('rules/tools', [RuleToolController::class, 'index'])->name('rules.tools');
    Route::apiResource('rules', RuleController::class)->except('show')->whereUuid('rule');
    Route::get('apps', [AppController::class, 'index'])->name('apps.index');
    Route::get('settings/delivery', [DeliverySettingsController::class, 'show'])->name('settings.delivery.show');
    Route::put('settings/delivery', [DeliverySettingsController::class, 'update'])->name('settings.delivery.update');
    Route::get('settings/privacy', [PrivacySettingsController::class, 'show'])->name('settings.privacy.show');
    Route::patch('settings/privacy', [PrivacySettingsController::class, 'update'])->name('settings.privacy.update');
    Route::get('settings/proactive', [ProactiveSettingsController::class, 'show'])->name('settings.proactive.show');
    Route::put('settings/proactive', [ProactiveSettingsController::class, 'update'])->name('settings.proactive.update');
    Route::get('settings/instructions', [InstructionsSettingsController::class, 'show'])->name('settings.instructions.show');
    Route::put('settings/instructions', [InstructionsSettingsController::class, 'update'])->name('settings.instructions.update');
    Route::get('settings/model', [ModelSettingsController::class, 'show'])->name('settings.model.show');
    Route::put('settings/model', [ModelSettingsController::class, 'update'])->name('settings.model.update');
    Route::delete('data', [OrbDataController::class, 'destroy'])->name('data.destroy');
    Route::get('styles', [StyleController::class, 'index'])->name('styles.index');
    Route::put('styles/{kind}', [StyleController::class, 'update'])->whereIn('kind', ['tone', 'design'])->name('styles.update');
    Route::post('styles/{kind}/revisions/{revision}/restore', [StyleRestoreController::class, 'store'])->whereIn('kind', ['tone', 'design'])->whereUuid('revision')->name('styles.restore');
    Route::post('messages/{message}/feedback', [MessageFeedbackController::class, 'store'])->whereUuid('message')->middleware('throttle:60,1')->name('messages.feedback.store');
    Route::delete('messages/{message}/feedback', [MessageFeedbackController::class, 'destroy'])->whereUuid('message')->name('messages.feedback.destroy');
    Route::post('transcriptions', [TranscriptionController::class, 'store'])->middleware('throttle:20,1')->name('transcriptions.store');
    Route::get('meetings', [MeetingController::class, 'index'])->middleware('throttle:30,1')->name('meetings.index');
    Route::post('meetings/prepare', [MeetingController::class, 'store'])->middleware('throttle:10,1')->name('meetings.prepare');
    Route::get('inbox', [InboxController::class, 'show'])->name('inbox.show');
    Route::patch('inbox', [InboxController::class, 'update'])->middleware('throttle:inbox-switches')->name('inbox.update');
    Route::post('inbox/messages/{message}/chat', [InboxSuggestionController::class, 'store'])->whereUuid('message')->middleware('throttle:20,1')->name('inbox.messages.chat');
    Route::post('inbox/labels', [InboxLabelController::class, 'store'])->name('inbox.labels.store');
    Route::patch('inbox/labels/{label}', [InboxLabelController::class, 'update'])->whereUuid('label')->name('inbox.labels.update');
    Route::delete('inbox/labels/{label}', [InboxLabelController::class, 'destroy'])->whereUuid('label')->name('inbox.labels.destroy');
    Route::get('reply-watches', [ReplyWatchController::class, 'index'])->name('reply-watches.index');
    Route::delete('reply-watches/{watch}', [ReplyWatchController::class, 'destroy'])->whereUuid('watch')->name('reply-watches.destroy');
    Route::delete('history', [ChatHistoryController::class, 'destroy'])->name('history.destroy');
    Route::get('memories', [MemoryController::class, 'index'])->name('memories.index');
    Route::delete('memories', [MemoryResetController::class, 'destroy'])->name('memories.reset');
    Route::delete('memories/{memory}', [MemoryController::class, 'destroy'])->whereUuid('memory')->name('memories.destroy');
    Route::post('schedules/pause', [ScheduledTasksPauseController::class, 'store'])->name('schedules.pause');
    Route::delete('schedules/pause', [ScheduledTasksPauseController::class, 'destroy'])->name('schedules.resume');
});
