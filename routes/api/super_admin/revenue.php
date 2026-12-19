<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Growth\AcquisitionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ActivationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Growth\ExpansionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\ActiveUserController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\AtRiskController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\ChurnController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\CohortController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\CreditRevenueController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\FailedPaymentController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\FunnelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\LifetimeValueController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\MrrMovementController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\MrrSeriesController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\OneTimeRevenueController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\RetentionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\RevenueExportController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\RevenueOverviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\RevenuePlanController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\TopCustomerController;
use App\Http\Controllers\Api\SuperAdmin\V1\Revenue\TrialController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Revenue and Growth Metrics
|--------------------------------------------------------------------------
|
| Revenue, subscriptions and growth metrics, for admins allowed to see
| revenue.
|
*/

/** @var list<string> $full */
Route::middleware([...$full, 'super-admin.can:revenue.view'])->group(function (): void {
    Route::prefix('revenue')->as('revenue.')->group(function (): void {
        Route::get('overview', [RevenueOverviewController::class, 'index'])->name('overview');
        Route::get('timeseries', [MrrSeriesController::class, 'index'])->name('timeseries');
        Route::get('mrr-movement', [MrrMovementController::class, 'index'])->name('mrr-movement');
        Route::get('plans', [RevenuePlanController::class, 'index'])->name('plans');
        Route::get('churn', [ChurnController::class, 'index'])->name('churn');
        Route::get('trials', [TrialController::class, 'index'])->name('trials');
        Route::get('one-time', [OneTimeRevenueController::class, 'index'])->name('one-time');
        Route::get('failed-payments', [FailedPaymentController::class, 'index'])->name('failed-payments');
        Route::get('cohorts', [CohortController::class, 'index'])->name('cohorts');
        Route::get('ltv', [LifetimeValueController::class, 'index'])->name('ltv');
        Route::get('credits', [CreditRevenueController::class, 'index'])->name('credits');
        Route::get('top-customers', [TopCustomerController::class, 'index'])->name('top-customers');
        Route::get('export', [RevenueExportController::class, 'index'])->middleware('throttle:super-admin-sensitive')->name('export');
    });

    Route::prefix('growth')->as('growth.')->group(function (): void {
        Route::get('funnel', [FunnelController::class, 'index'])->name('funnel');
        Route::get('active-users', [ActiveUserController::class, 'index'])->name('active-users');
        Route::get('retention', [RetentionController::class, 'index'])->name('retention');
        Route::get('activation', [ActivationController::class, 'index'])->name('activation');
        Route::get('acquisition', [AcquisitionController::class, 'index'])->name('acquisition');
        Route::get('expansion', [ExpansionController::class, 'index'])->name('expansion');
        Route::get('at-risk', [AtRiskController::class, 'index'])->name('at-risk');
    });
});
