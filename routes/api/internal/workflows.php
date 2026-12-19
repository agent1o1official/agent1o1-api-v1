<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Agents\FolderAgentController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderDraftController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderDraftVersionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderExplanationController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderImprovementController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderMessageController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderMessageStreamController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderModelAvailabilityController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderNodeConfigController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderNodeSuggestionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderPromotionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\BuilderSessionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\CreditUsageController;
use App\Http\Controllers\Api\Internal\V1\Workflows\FolderController;
use App\Http\Controllers\Api\Internal\V1\Workflows\FolderWorkflowController;
use App\Http\Controllers\Api\Internal\V1\Workflows\PublishApprovalPolicyController;
use App\Http\Controllers\Api\Internal\V1\Workflows\PublishRequestController;
use App\Http\Controllers\Api\Internal\V1\Workflows\PublishRequestDecisionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\PublishRequestWithdrawalController;
use App\Http\Controllers\Api\Internal\V1\Workflows\RecentNodeController;
use App\Http\Controllers\Api\Internal\V1\Workflows\RunContinueController;
use App\Http\Controllers\Api\Internal\V1\Workflows\RunRetryController;
use App\Http\Controllers\Api\Internal\V1\Workflows\RunStatsController;
use App\Http\Controllers\Api\Internal\V1\Workflows\TagController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowDryRunController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowDuplicateController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowFavoriteController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowGraphController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowInterfaceController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowInterfaceRunController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowNodePinController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowNodeTestController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowPublishRequestController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowRunController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowSummaryController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowTagController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowTrashController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowValidationController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowVersionController;
use App\Http\Controllers\Api\Internal\V1\Workflows\WorkflowVersionRestoreController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Workflows
|--------------------------------------------------------------------------
|
| Workflows and everything around them: the dashboard's run and credit
| stats, editing, versions, runs and tests, publish requests and the
| approval policy, and the AI workflow builder's sessions.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->group(function (): void {
    Route::get('dashboard/run-stats', [RunStatsController::class, 'index'])->name('dashboard.run-stats');
    Route::get('dashboard/credit-usage', [CreditUsageController::class, 'index'])->name('dashboard.credit-usage');
    Route::get('billing/usage-insights', [CreditUsageController::class, 'index'])->name('billing.usage-insights');
    Route::get('nodes/recently-used', [RecentNodeController::class, 'index'])->name('nodes.recently-used');

    Route::prefix('workflows')->as('workflows.')->group(function (): void {
        Route::get('/', [WorkflowController::class, 'index'])->name('index');
        Route::post('/', [WorkflowController::class, 'store'])->name('store');
        Route::get('summary', [WorkflowSummaryController::class, 'show'])->name('summary');
        Route::get('trash', [WorkflowTrashController::class, 'index'])->name('trash');
        Route::get('{workflow}', [WorkflowController::class, 'show'])->whereUuid('workflow')->name('show');
        Route::patch('{workflow}', [WorkflowController::class, 'update'])->whereUuid('workflow')->name('update');
        Route::delete('{workflow}', [WorkflowController::class, 'destroy'])->whereUuid('workflow')->name('destroy');
        Route::post('{workflow}/restore', [WorkflowTrashController::class, 'update'])->whereUuid('workflow')->name('restore');
        Route::delete('{workflow}/force', [WorkflowTrashController::class, 'destroy'])->whereUuid('workflow')->name('force-destroy');
        Route::post('{workflow}/duplicate', [WorkflowDuplicateController::class, 'store'])->whereUuid('workflow')->name('duplicate');
        Route::put('{workflow}/graph', [WorkflowGraphController::class, 'update'])->whereUuid('workflow')->name('graph');
        Route::get('{workflow}/interface', [WorkflowInterfaceController::class, 'show'])->whereUuid('workflow')->name('interface.show');
        Route::put('{workflow}/interface', [WorkflowInterfaceController::class, 'update'])->whereUuid('workflow')->name('interface.update');
        Route::post('{workflow}/interface/runs', [WorkflowInterfaceRunController::class, 'store'])->whereUuid('workflow')->name('interface.runs.store');
        Route::post('{workflow}/runs', [WorkflowRunController::class, 'store'])->whereUuid('workflow')->name('runs.store');
        Route::post('{workflow}/validate', [WorkflowValidationController::class, 'store'])->whereUuid('workflow')->name('validate');
        Route::post('{workflow}/dry-run', [WorkflowDryRunController::class, 'store'])->whereUuid('workflow')->name('dry-run');
        Route::post('{workflow}/nodes/{node}/test', [WorkflowNodeTestController::class, 'store'])->whereUuid(['workflow', 'node'])->name('nodes.test');
        Route::get('{workflow}/versions', [WorkflowVersionController::class, 'index'])->whereUuid('workflow')->name('versions.index');
        Route::post('{workflow}/versions', [WorkflowVersionController::class, 'store'])->whereUuid('workflow')->name('versions.store');
        Route::get('{workflow}/versions/{version}', [WorkflowVersionController::class, 'show'])->whereUuid(['workflow', 'version'])->name('versions.show');
        Route::post('{workflow}/versions/{version}/restore', [WorkflowVersionRestoreController::class, 'store'])->whereUuid(['workflow', 'version'])->name('versions.restore');
        Route::put('{workflow}/tags', [WorkflowTagController::class, 'update'])->whereUuid('workflow')->name('tags.sync');
        Route::post('{workflow}/nodes/{node}/pin', [WorkflowNodePinController::class, 'store'])->whereUuid(['workflow', 'node'])->name('nodes.pin');
        Route::delete('{workflow}/nodes/{node}/pin', [WorkflowNodePinController::class, 'destroy'])->whereUuid(['workflow', 'node'])->name('nodes.unpin');
        Route::patch('{workflow}/favorite', [WorkflowFavoriteController::class, 'update'])->whereUuid('workflow')->name('favorite.update');
        Route::get('{workflow}/publish-requests', [WorkflowPublishRequestController::class, 'index'])->whereUuid('workflow')->name('publish-requests.index');
        Route::post('{workflow}/publish-requests', [WorkflowPublishRequestController::class, 'store'])->whereUuid('workflow')->name('publish-requests.store');
        Route::get('{workflow}/publish-requests/{publishRequest}', [WorkflowPublishRequestController::class, 'show'])->whereUuid(['workflow', 'publishRequest'])->name('publish-requests.show');
        Route::post('{workflow}/publish-requests/{publishRequest}/approve', [PublishRequestDecisionController::class, 'store'])->whereUuid(['workflow', 'publishRequest'])->name('publish-requests.approve');
        Route::post('{workflow}/publish-requests/{publishRequest}/reject', [PublishRequestDecisionController::class, 'destroy'])->whereUuid(['workflow', 'publishRequest'])->name('publish-requests.reject');
        Route::post('{workflow}/publish-requests/{publishRequest}/withdraw', [PublishRequestWithdrawalController::class, 'store'])->whereUuid(['workflow', 'publishRequest'])->name('publish-requests.withdraw');
    });

    Route::get('publish-approval-policy', [PublishApprovalPolicyController::class, 'show'])->name('publish-approval-policy.show');
    Route::put('publish-approval-policy', [PublishApprovalPolicyController::class, 'update'])->name('publish-approval-policy.update');
    Route::get('publish-requests', [PublishRequestController::class, 'index'])->name('publish-requests.index');

    Route::post('runs/{run}/retry', [RunRetryController::class, 'store'])->whereUuid('run')->name('runs.retry');
    Route::post('runs/{run}/continue', [RunContinueController::class, 'store'])->whereUuid('run')->name('runs.continue');

    Route::prefix('workflow-builder-sessions')->as('workflow-builder-sessions.')->group(function (): void {
        Route::get('/', [BuilderSessionController::class, 'index'])->name('index');
        Route::post('/', [BuilderSessionController::class, 'store'])->middleware('throttle:workflow-builder-messages')->name('store');
        Route::get('model-availability', [BuilderModelAvailabilityController::class, 'show'])->name('model-availability');
        Route::get('{session}', [BuilderSessionController::class, 'show'])->whereUuid('session')->name('show');
        Route::patch('{session}', [BuilderSessionController::class, 'update'])->whereUuid('session')->name('update');
        Route::delete('{session}', [BuilderSessionController::class, 'destroy'])->whereUuid('session')->name('destroy');
        Route::patch('{session}/draft', [BuilderDraftController::class, 'update'])->whereUuid('session')->name('draft');
        Route::post('{session}/promote', [BuilderPromotionController::class, 'store'])->whereUuid('session')->name('promote');
        Route::get('{session}/messages', [BuilderMessageController::class, 'index'])->whereUuid('session')->name('messages.index');
        Route::post('{session}/messages', [BuilderMessageController::class, 'store'])->whereUuid('session')->middleware('throttle:workflow-builder-messages')->name('messages.store');
        Route::get('{session}/messages/{message}', [BuilderMessageController::class, 'show'])->whereUuid(['session', 'message'])->name('messages.show');
        Route::get('{session}/messages/{message}/stream', BuilderMessageStreamController::class)->whereUuid(['session', 'message'])->name('messages.stream');
        Route::get('{session}/versions', [BuilderDraftVersionController::class, 'index'])->whereUuid('session')->name('versions.index');
        Route::post('{session}/versions/{version}/restore', [BuilderDraftVersionController::class, 'store'])->whereUuid(['session', 'version'])->name('versions.restore');
        Route::prefix('{session}/assist')->whereUuid('session')->as('assist.')->middleware('throttle:workflow-builder-assist')->group(function (): void {
            Route::post('suggest-nodes', BuilderNodeSuggestionController::class)->name('suggest-nodes');
            Route::post('configure-node', BuilderNodeConfigController::class)->name('configure-node');
            Route::post('explain', BuilderExplanationController::class)->name('explain');
            Route::post('suggest-improvements', BuilderImprovementController::class)->name('suggest-improvements');
        });
    });

    Route::prefix('folders')->as('folders.')->group(function (): void {
        Route::get('/', [FolderController::class, 'index'])->name('index');
        Route::post('/', [FolderController::class, 'store'])->name('store');
        Route::post('move-workflows', [FolderWorkflowController::class, 'store'])->name('move-workflows');
        Route::post('move-agents', [FolderAgentController::class, 'store'])->name('move-agents');
        Route::patch('{folder}', [FolderController::class, 'update'])->whereUuid('folder')->name('update');
        Route::delete('{folder}', [FolderController::class, 'destroy'])->whereUuid('folder')->name('destroy');
    });

    Route::prefix('tags')->as('tags.')->group(function (): void {
        Route::get('/', [TagController::class, 'index'])->name('index');
        Route::post('/', [TagController::class, 'store'])->name('store');
        Route::patch('{tag}', [TagController::class, 'update'])->whereUuid('tag')->name('update');
        Route::delete('{tag}', [TagController::class, 'destroy'])->whereUuid('tag')->name('destroy');
    });
});
