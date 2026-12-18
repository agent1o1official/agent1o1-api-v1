<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Approvals\ApprovalController;
use App\Http\Controllers\Api\Internal\V1\Approvals\ApprovalDecisionBatchController;
use App\Http\Controllers\Api\Internal\V1\Approvals\ApprovalDecisionController;
use App\Http\Controllers\Approvals\ApprovalEmailDecisionController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('approvals.')->group(function (): void {
    Route::get('approvals', [ApprovalController::class, 'index'])->name('index');
    Route::get('approvals/{approval}', [ApprovalController::class, 'show'])->whereUuid('approval')->name('show');
    Route::post('approvals/decisions', [ApprovalDecisionBatchController::class, 'store'])->name('decisions');
    Route::post('approvals/{approval}/decision', [ApprovalDecisionController::class, 'store'])->whereUuid('approval')->name('decision');
    Route::get('dashboard/pending-approvals', [ApprovalController::class, 'index'])->name('pending');
});

Route::prefix('approvals/{approval}/email-decision')->whereUuid('approval')->middleware(['signed', 'throttle:30,1'])->as('approvals.email-decision.')->group(function (): void {
    Route::get('/', [ApprovalEmailDecisionController::class, 'show'])->name('show');
    Route::post('/', [ApprovalEmailDecisionController::class, 'store'])->name('store');
});
