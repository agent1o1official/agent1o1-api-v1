<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Agents\AgentController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentConversationMessageController;
use App\Http\Controllers\Api\Internal\V1\Agents\AgentDuplicateController;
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
});
