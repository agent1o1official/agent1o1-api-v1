<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Agents\AgentApprovalController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentChatPageController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationMessageController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentDeploymentController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentDraftController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentDuplicateController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalCaseController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalRunController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalSuiteController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentInstructionController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentMemoryController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentPlanController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentPolicyController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionApplyController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionDismissController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionRunController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionSettingsController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentRestoreController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentScoreController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentScoringSettingsController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentTagController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentToolController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentTrashController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentTrustController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentVersionController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentVersionRestoreController;
use App\Http\Controllers\Api\Internal\V1\Agents\PublicChatAttachmentController;
use App\Http\Controllers\Api\Internal\V1\Agents\PublicChatConversationController;
use App\Http\Controllers\Api\Internal\V1\Agents\PublicChatMessageController;
use App\Http\Controllers\Api\Internal\V1\Agents\PublicChatPageController;
use App\Http\Controllers\Api\Internal\V1\Agents\PublicChatUnlockController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Agents
|--------------------------------------------------------------------------
|
| A workspace's agents and everything that belongs to one: versions,
| tools, conversations and plans, evals, reflections, memories, trust,
| scoring, its chat page and its channel deployments.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('agents.')->group(function (): void {
    Route::apiResource('agents', AgentController::class)->whereUuid('agent')->names(['index' => 'index', 'store' => 'store', 'show' => 'show', 'update' => 'update', 'destroy' => 'destroy']);
    Route::post('agents/{agent}/restore', [AgentRestoreController::class, 'store'])->whereUuid('agent')->withTrashed()->name('restore');
    Route::post('agents/{agent}/duplicate', [AgentDuplicateController::class, 'store'])->whereUuid('agent')->name('duplicate');
    Route::get('agent-policy', [AgentPolicyController::class, 'show'])->name('policy.show');
    Route::put('agent-policy', [AgentPolicyController::class, 'update'])->name('policy.update');
    Route::post('agents/draft', [AgentDraftController::class, 'store'])->middleware('throttle:20,1')->name('draft');
    Route::delete('agents/{agent}/force', [AgentTrashController::class, 'destroy'])->whereUuid('agent')->withTrashed()->name('force-destroy');
    Route::put('agents/{agent}/tags', [AgentTagController::class, 'update'])->whereUuid('agent')->name('tags.sync');
    Route::get('agents/{agent}/scoring-settings', [AgentScoringSettingsController::class, 'show'])->whereUuid('agent')->name('scoring-settings.show');
    Route::patch('agents/{agent}/scoring-settings', [AgentScoringSettingsController::class, 'update'])->whereUuid('agent')->name('scoring-settings.update');
    Route::get('agents/{agent}/scores', [AgentScoreController::class, 'index'])->whereUuid('agent')->name('scores.index');
    Route::post('agents/{agent}/conversations/{conversation}/score', [AgentScoreController::class, 'store'])->whereUuid(['agent', 'conversation'])->middleware('throttle:20,1')->name('scores.store');
    Route::get('agents/{agent}/tools', [AgentToolController::class, 'index'])->whereUuid('agent')->name('tools.index');
    Route::post('agents/{agent}/tools', [AgentToolController::class, 'store'])->whereUuid('agent')->name('tools.store');
    Route::patch('agents/{agent}/tools/{tool}', [AgentToolController::class, 'update'])->whereUuid(['agent', 'tool'])->name('tools.update');
    Route::delete('agents/{agent}/tools/{tool}', [AgentToolController::class, 'destroy'])->whereUuid(['agent', 'tool'])->name('tools.destroy');
    Route::get('agents/{agent}/versions', [AgentVersionController::class, 'index'])->whereUuid('agent')->name('versions.index');
    Route::post('agents/{agent}/versions', [AgentVersionController::class, 'store'])->whereUuid('agent')->name('versions.store');
    Route::get('agents/{agent}/versions/{version}', [AgentVersionController::class, 'show'])->whereUuid('agent')->whereNumber('version')->name('versions.show');
    Route::post('agents/{agent}/versions/{version}/restore', [AgentVersionRestoreController::class, 'store'])->whereUuid('agent')->whereNumber('version')->name('versions.restore');
    Route::get('agents/{agent}/conversations', [AgentConversationController::class, 'index'])->whereUuid('agent')->name('conversations.index');
    Route::post('agents/{agent}/conversations', [AgentConversationController::class, 'store'])->whereUuid('agent')->middleware('throttle:60,1')->name('conversations.store');
    Route::get('agents/{agent}/conversations/{conversation}', [AgentConversationController::class, 'show'])->whereUuid(['agent', 'conversation'])->name('conversations.show');
    Route::patch('agents/{agent}/conversations/{conversation}', [AgentConversationController::class, 'update'])->whereUuid(['agent', 'conversation'])->name('conversations.update');
    Route::delete('agents/{agent}/conversations/{conversation}', [AgentConversationController::class, 'destroy'])->whereUuid(['agent', 'conversation'])->name('conversations.destroy');
    Route::get('agents/{agent}/conversations/{conversation}/plans', [AgentPlanController::class, 'index'])->whereUuid(['agent', 'conversation'])->name('plans.index');
    Route::patch('agents/{agent}/conversations/{conversation}/plans/{plan}', [AgentPlanController::class, 'update'])->whereUuid(['agent', 'conversation', 'plan'])->name('plans.update');
    Route::post('agents/{agent}/conversations/{conversation}/messages', [AgentConversationMessageController::class, 'store'])->whereUuid(['agent', 'conversation'])->middleware('throttle:60,1')->name('conversations.messages.store');
    Route::get('agents/{agent}/eval-suites', [AgentEvalSuiteController::class, 'index'])->whereUuid('agent')->name('eval-suites.index');
    Route::post('agents/{agent}/eval-suites', [AgentEvalSuiteController::class, 'store'])->whereUuid('agent')->name('eval-suites.store');
    Route::get('agent-eval-suites/{suite}', [AgentEvalSuiteController::class, 'show'])->whereUuid('suite')->name('eval-suites.show');
    Route::patch('agent-eval-suites/{suite}', [AgentEvalSuiteController::class, 'update'])->whereUuid('suite')->name('eval-suites.update');
    Route::delete('agent-eval-suites/{suite}', [AgentEvalSuiteController::class, 'destroy'])->whereUuid('suite')->name('eval-suites.destroy');
    Route::post('agent-eval-suites/{suite}/cases', [AgentEvalCaseController::class, 'store'])->whereUuid('suite')->name('eval-cases.store');
    Route::patch('agent-eval-cases/{case}', [AgentEvalCaseController::class, 'update'])->whereUuid('case')->name('eval-cases.update');
    Route::delete('agent-eval-cases/{case}', [AgentEvalCaseController::class, 'destroy'])->whereUuid('case')->name('eval-cases.destroy');
    Route::get('agent-eval-suites/{suite}/runs', [AgentEvalRunController::class, 'index'])->whereUuid('suite')->name('eval-runs.index');
    Route::post('agent-eval-suites/{suite}/runs', [AgentEvalRunController::class, 'store'])->whereUuid('suite')->middleware('throttle:10,1')->name('eval-runs.store');
    Route::get('agent-eval-runs/{run}', [AgentEvalRunController::class, 'show'])->whereUuid('run')->name('eval-runs.show');
    Route::get('agents/{agent}/reflection-settings', [AgentReflectionSettingsController::class, 'show'])->whereUuid('agent')->name('reflection-settings.show');
    Route::patch('agents/{agent}/reflection-settings', [AgentReflectionSettingsController::class, 'update'])->whereUuid('agent')->name('reflection-settings.update');
    Route::get('agents/{agent}/reflection-runs', [AgentReflectionRunController::class, 'index'])->whereUuid('agent')->name('reflection-runs.index');
    Route::post('agents/{agent}/reflection-runs', [AgentReflectionRunController::class, 'store'])->whereUuid('agent')->middleware('throttle:5,1')->name('reflection-runs.store');
    Route::get('agents/{agent}/reflections', [AgentReflectionController::class, 'index'])->whereUuid('agent')->name('reflections.index');
    Route::post('agent-reflections/{reflection}/apply', [AgentReflectionApplyController::class, 'store'])->whereUuid('reflection')->name('reflections.apply');
    Route::post('agent-reflections/{reflection}/dismiss', [AgentReflectionDismissController::class, 'store'])->whereUuid('reflection')->name('reflections.dismiss');
    Route::post('agents/{agent}/instructions/improve', [AgentInstructionController::class, 'store'])->whereUuid('agent')->middleware('throttle:20,1')->name('instructions.improve');
    Route::get('agents/{agent}/approvals', [AgentApprovalController::class, 'index'])->whereUuid('agent')->name('approvals.index');
    Route::get('agents/{agent}/trust', [AgentTrustController::class, 'index'])->whereUuid('agent')->name('trust.index');
    Route::post('agents/{agent}/trust', [AgentTrustController::class, 'store'])->whereUuid('agent')->name('trust.store');
    Route::delete('agents/{agent}/trust/{tool}', [AgentTrustController::class, 'destroy'])->whereUuid('agent')->where('tool', '[A-Za-z0-9_.:-]+')->name('trust.destroy');
    Route::get('agents/{agent}/memories', [AgentMemoryController::class, 'index'])->whereUuid('agent')->name('memories.index');
    Route::post('agents/{agent}/memories', [AgentMemoryController::class, 'store'])->whereUuid('agent')->name('memories.store');
    Route::patch('agents/{agent}/memories/{memory}', [AgentMemoryController::class, 'update'])->whereUuid(['agent', 'memory'])->name('memories.update');
    Route::delete('agents/{agent}/memories/{memory}', [AgentMemoryController::class, 'destroy'])->whereUuid(['agent', 'memory'])->name('memories.destroy');
    Route::get('agent-reflections/{reflection}', [AgentReflectionController::class, 'show'])->whereUuid('reflection')->name('reflections.show');
    Route::get('agent-reflection-runs/{run}', [AgentReflectionRunController::class, 'show'])->whereUuid('run')->name('reflection-runs.show');
    Route::get('agents/{agent}/chat-page', [AgentChatPageController::class, 'show'])->whereUuid('agent')->name('chat-page.show');
    Route::post('agents/{agent}/chat-page', [AgentChatPageController::class, 'store'])->whereUuid('agent')->name('chat-page.store');
    Route::patch('agents/{agent}/chat-page', [AgentChatPageController::class, 'update'])->whereUuid('agent')->name('chat-page.update');
    Route::delete('agents/{agent}/chat-page', [AgentChatPageController::class, 'destroy'])->whereUuid('agent')->name('chat-page.destroy');
    Route::get('agents/{agent}/deployments', [AgentDeploymentController::class, 'index'])->whereUuid('agent')->name('deployments.index');
    Route::post('agents/{agent}/deployments', [AgentDeploymentController::class, 'store'])->whereUuid('agent')->name('deployments.store');
    Route::patch('agent-deployments/{deployment}', [AgentDeploymentController::class, 'update'])->whereUuid('deployment')->name('deployments.update');
    Route::delete('agent-deployments/{deployment}', [AgentDeploymentController::class, 'destroy'])->whereUuid('deployment')->name('deployments.destroy');
});

/*
|--------------------------------------------------------------------------
| Public Chat Pages
|--------------------------------------------------------------------------
|
| An agent's public chat page, opened by its `{slug}`. No sign-in: each
| route has its own rate limit, and a password-protected page is unlocked
| first.
|
*/

Route::prefix('a/{slug}')->where(['slug' => '[A-Za-z0-9-]{3,64}'])->as('public-chat.')->group(function (): void {
    Route::get('/', [PublicChatPageController::class, 'show'])->middleware('throttle:chat-page-reads')->name('show');
    Route::post('unlock', [PublicChatUnlockController::class, 'store'])->middleware('throttle:chat-page-unlock')->name('unlock');
    Route::post('conversation', [PublicChatConversationController::class, 'store'])->middleware('throttle:chat-page-starts')->name('conversation.store');
    Route::get('conversation', [PublicChatConversationController::class, 'show'])->middleware('throttle:chat-page-reads')->name('conversation.show');
    Route::post('conversation/messages', [PublicChatMessageController::class, 'store'])->middleware('throttle:chat-page-messages')->name('messages.store');
    Route::get('conversation/attachments/{attachment}', [PublicChatAttachmentController::class, 'show'])->whereUuid('attachment')->middleware('throttle:chat-page-reads')->name('attachments.show');
});
