<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Billing\BillingController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditController;
use App\Http\Controllers\Api\Internal\V1\Billing\PlanController;
use App\Http\Controllers\Api\Internal\V1\Billing\SubscriptionController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/billing')
    ->whereUuid('workspace')
    ->middleware(['auth:api', 'workspace.member'])
    ->as('billing.')
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [BillingController::class, 'show'])->name('show');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('credits', [CreditController::class, 'index'])->name('credits.index');
        Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
    });
