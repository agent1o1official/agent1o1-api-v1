<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Agents\AgentController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationMessageController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentDuplicateController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalCaseController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalRunController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentEvalSuiteController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionApplyController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionDismissController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionRunController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentReflectionSettingsController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentRestoreController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentToolController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentVersionController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentVersionRestoreController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('agents.')->group(function (): void {
    Route::apiResource('agents', AgentController::class)->whereUuid('agent')->names(['index' => 'index', 'store' => 'store', 'show' => 'show', 'update' => 'update', 'destroy' => 'destroy']);
    Route::post('agents/{agent}/restore', [AgentRestoreController::class, 'store'])->whereUuid('agent')->withTrashed()->name('restore');
    Route::post('agents/{agent}/duplicate', [AgentDuplicateController::class, 'store'])->whereUuid('agent')->name('duplicate');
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
    Route::delete('agents/{agent}/conversations/{conversation}', [AgentConversationController::class, 'destroy'])->whereUuid(['agent', 'conversation'])->name('conversations.destroy');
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
});
