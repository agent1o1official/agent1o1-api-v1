<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Billing\CreditGrantController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\CreditRevokeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\CreditTransactionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\PaymentGatewayController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\PlanGrantController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\RefundController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\WebhookFailureController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\WebhookReplayController;
use App\Http\Controllers\Api\SuperAdmin\V1\Billing\WorkspaceBillingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing Support
|--------------------------------------------------------------------------
|
| Gateways, failed webhooks and a workspace's billing history. Granting or
| revoking credits, extending a plan and refunds move money or
| entitlement, so they are throttled and idempotent (`$moving`); webhook
| replays are throttled.
|
*/

/** @var list<string> $full */
$moving = ['throttle:super-admin-sensitive', 'super-admin.idempotent'];

Route::prefix('billing')->as('billing.')->middleware($full)->group(function () use ($moving): void {
    Route::middleware('super-admin.can:billing.view')->group(function (): void {
        Route::get('gateways', [PaymentGatewayController::class, 'index'])->name('gateways');
        Route::get('webhooks/failures', [WebhookFailureController::class, 'index'])->name('webhooks.failures');
        Route::get('workspaces/{workspace}', [WorkspaceBillingController::class, 'show'])->whereUuid('workspace')->name('show');
        Route::get('workspaces/{workspace}/credit-transactions', [CreditTransactionController::class, 'index'])->whereUuid('workspace')->name('credit-transactions');
        Route::get('workspaces/{workspace}/credit-grants', [CreditGrantController::class, 'index'])->whereUuid('workspace')->name('credit-grants');
        Route::get('workspaces/{workspace}/plan-grants', [PlanGrantController::class, 'index'])->whereUuid('workspace')->name('plan-grants.index');
    });

    Route::middleware(['super-admin.can:billing.grant-credits', ...$moving])->group(function (): void {
        Route::post('workspaces/{workspace}/credits/grant', [CreditGrantController::class, 'store'])->whereUuid('workspace')->name('credits.grant');
        Route::post('workspaces/{workspace}/credits/revoke', [CreditRevokeController::class, 'store'])->whereUuid('workspace')->name('credits.revoke');
    });

    Route::middleware(['super-admin.can:billing.extend-plan', ...$moving])->group(function (): void {
        Route::post('workspaces/{workspace}/plan-grants', [PlanGrantController::class, 'store'])->whereUuid('workspace')->name('plan-grants.store');
        Route::delete('plan-grants/{grant}', [PlanGrantController::class, 'destroy'])->whereUuid('grant')->name('plan-grants.destroy');
    });

    Route::post('workspaces/{workspace}/refunds', [RefundController::class, 'store'])->middleware(['super-admin.can:billing.refund', ...$moving])->whereUuid('workspace')->name('refunds.store');
    Route::post('webhooks/{eventId}/replay', [WebhookReplayController::class, 'store'])->middleware(['super-admin.can:billing.replay-webhooks', 'throttle:super-admin-sensitive'])->where('eventId', '[A-Za-z0-9_]+')->name('webhooks.replay');
});
