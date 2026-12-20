<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Billing\BillingController;
use App\Http\Controllers\Api\Internal\V1\Billing\BillingPortalController;
use App\Http\Controllers\Api\Internal\V1\Billing\CancellationController;
use App\Http\Controllers\Api\Internal\V1\Billing\CancellationOfferController;
use App\Http\Controllers\Api\Internal\V1\Billing\CancelSubscriptionController;
use App\Http\Controllers\Api\Internal\V1\Billing\CheckoutController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditNotificationController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditOverageController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditPackCheckoutController;
use App\Http\Controllers\Api\Internal\V1\Billing\CreditPackController;
use App\Http\Controllers\Api\Internal\V1\Billing\InvoiceController;
use App\Http\Controllers\Api\Internal\V1\Billing\PlanChangePreviewController;
use App\Http\Controllers\Api\Internal\V1\Billing\PlanController;
use App\Http\Controllers\Api\Internal\V1\Billing\PurchasedCreditPackController;
use App\Http\Controllers\Api\Internal\V1\Billing\RazorpayConfirmationController;
use App\Http\Controllers\Api\Internal\V1\Billing\ReferralClaimController;
use App\Http\Controllers\Api\Internal\V1\Billing\ReferralController;
use App\Http\Controllers\Api\Internal\V1\Billing\ReferralVisitController;
use App\Http\Controllers\Api\Internal\V1\Billing\ResumeSubscriptionController;
use App\Http\Controllers\Api\Internal\V1\Billing\SubscriptionController;
use App\Http\Controllers\Api\Internal\V1\Billing\UpcomingInvoiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Billing
|--------------------------------------------------------------------------
|
| A workspace's plan, subscription, credits, overage, credit packs,
| invoices and cancellation flow. `invoices/upcoming` is declared before
| `invoices/{invoiceId}` so the literal isn't read as an id.
|
*/

Route::prefix('workspaces/{workspace}/billing')
    ->whereUuid('workspace')
    ->middleware(['auth:api', 'workspace.member'])
    ->as('billing.')
    ->scopeBindings()
    ->group(function (): void {
        Route::get('/', [BillingController::class, 'show'])->name('show');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('credits', [CreditController::class, 'index'])->name('credits.index');
        Route::get('overage', [CreditOverageController::class, 'show'])->name('overage.show');
        Route::put('overage', [CreditOverageController::class, 'update'])->name('overage.update');
        Route::get('credit-notifications', [CreditNotificationController::class, 'show'])->name('credit-notifications.show');
        Route::put('credit-notifications', [CreditNotificationController::class, 'update'])->name('credit-notifications.update');
        Route::get('credit-packs', [CreditPackController::class, 'index'])->name('credit-packs.index');
        Route::get('credit-packs/purchased', [PurchasedCreditPackController::class, 'index'])->name('credit-packs.purchased');
        Route::post('credit-packs/checkout', [CreditPackCheckoutController::class, 'store'])->name('credit-packs.checkout');
        Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
        Route::get('subscription/preview', [PlanChangePreviewController::class, 'show'])->name('subscription.preview');
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/upcoming', [UpcomingInvoiceController::class, 'show'])->name('invoices.upcoming');
        Route::get('invoices/{invoiceId}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('subscription/checkout', [CheckoutController::class, 'store'])->name('subscription.checkout');
        Route::get('subscription/cancellation', [CancellationController::class, 'show'])->name('subscription.cancellation.show');
        Route::post('subscription/cancellation/accept-offer', [CancellationOfferController::class, 'store'])->name('subscription.cancellation.accept');
        Route::post('subscription/cancel', [CancelSubscriptionController::class, 'store'])->name('subscription.cancel');
        Route::post('subscription/resume', [ResumeSubscriptionController::class, 'store'])->name('subscription.resume');
        Route::post('portal', [BillingPortalController::class, 'store'])->name('portal.store');
        Route::post('razorpay/confirm', [RazorpayConfirmationController::class, 'store'])->name('razorpay.confirm');
    });

/*
|--------------------------------------------------------------------------
| Referrals
|--------------------------------------------------------------------------
|
| Recording a referral link visit (no sign-in), and a member's own
| referral link and rewards.
|
*/

Route::prefix('referrals')->as('referrals.')->group(function (): void {
    Route::post('visits', [ReferralVisitController::class, 'store'])->middleware('throttle:referral-visits')->name('visits.store');

    Route::middleware('auth:api')->group(function (): void {
        Route::get('/', [ReferralController::class, 'show'])->name('show');
        Route::patch('/', [ReferralController::class, 'update'])->middleware('throttle:20,1')->name('update');
        Route::post('claim', [ReferralClaimController::class, 'store'])->middleware('throttle:referral-claims')->name('claim');
    });
});
