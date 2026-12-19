<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\AiCallController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\AnalystController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\CreditUtilisationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\CustomerEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\CustomerEconomicsDetailController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\EconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\EconomicsSeriesController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\ExperimentController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\ExperimentRunController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\FeatureEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\ForecastController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\LiveOperationsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\ModelEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\PlanEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\PricingSimulationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RecommendationApplicationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RecommendationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RiskController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RoutingSimulationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\SpendControlController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\WeeklyBriefingController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\WorkspaceThrottleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Intelligence
|--------------------------------------------------------------------------
|
| Unit economics, forecasts, risks, pricing and routing simulations, the
| weekly briefing and analyst, experiments and recommendations, plus live
| AI calls, traces and spend controls.
|
*/

/** @var list<string> $full */
Route::prefix('intelligence')->as('intelligence.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:revenue.view')->group(function (): void {
        Route::get('economics', [EconomicsController::class, 'index'])->name('economics');
        Route::get('economics/customers', [CustomerEconomicsController::class, 'index'])->name('economics.customers');
        Route::get('economics/plans', [PlanEconomicsController::class, 'index'])->name('economics.plans');
        Route::get('forecasts/{kind}', [ForecastController::class, 'show'])->whereIn('kind', ['revenue', 'spend', 'margin', 'accuracy', 'credit-run-out'])->name('forecasts');
        Route::get('risks/{list}', [RiskController::class, 'show'])->whereIn('list', ['margin-at-risk', 'churn', 'upgrade', 'abuse'])->name('risks');
        Route::get('economics/timeseries', [EconomicsSeriesController::class, 'index'])->name('economics.timeseries');
        Route::get('economics/models', [ModelEconomicsController::class, 'index'])->name('economics.models');
        Route::get('economics/features', [FeatureEconomicsController::class, 'index'])->name('economics.features');
        Route::get('economics/customers/{workspace}', [CustomerEconomicsDetailController::class, 'show'])->whereUuid('workspace')->name('economics.customer');
        Route::get('economics/credit-utilization', [CreditUtilisationController::class, 'index'])->name('economics.credit-utilization');
        Route::post('simulate/pricing', [PricingSimulationController::class, 'store'])->name('simulate.pricing');
        Route::post('simulate/routing', [RoutingSimulationController::class, 'store'])->name('simulate.routing');
        Route::get('briefing', [WeeklyBriefingController::class, 'index'])->name('briefing');
        Route::post('analyst', [AnalystController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('analyst');
        Route::get('experiments', [ExperimentController::class, 'index'])->name('experiments.index');
        Route::get('experiments/{experiment}', [ExperimentController::class, 'show'])->whereUuid('experiment')->name('experiments.show');
        Route::get('recommendations', [RecommendationController::class, 'index'])->name('recommendations.index');
    });

    Route::middleware('super-admin.can:pricing.manage')->group(function (): void {
        Route::post('recommendations/refresh', [RecommendationController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('recommendations.refresh');
        Route::post('experiments', [ExperimentController::class, 'store'])->name('experiments.store');
        Route::post('experiments/{experiment}/start', [ExperimentRunController::class, 'store'])->whereUuid('experiment')->name('experiments.start');
        Route::post('experiments/{experiment}/stop', [ExperimentRunController::class, 'destroy'])->whereUuid('experiment')->name('experiments.stop');
        Route::patch('recommendations/{recommendation}', [RecommendationController::class, 'update'])->whereUuid('recommendation')->name('recommendations.update');
        Route::post('recommendations/{recommendation}/apply', [RecommendationApplicationController::class, 'store'])->whereUuid('recommendation')->middleware('throttle:super-admin-sensitive')->name('recommendations.apply');
    });

    Route::middleware('super-admin.can:models.view')->group(function (): void {
        Route::get('live', [LiveOperationsController::class, 'index'])->name('live');
        Route::get('spend-controls', [SpendControlController::class, 'index'])->name('spend-controls.show');
        Route::get('calls', [AiCallController::class, 'index'])->name('calls');
        Route::get('traces/{traceId}', [AiCallController::class, 'show'])->where('traceId', '[A-Za-z0-9-]{1,64}')->name('traces.show');
    });

    Route::middleware('super-admin.can:system.manage')->group(function (): void {
        Route::put('spend-controls', [SpendControlController::class, 'update'])->middleware('throttle:super-admin-sensitive')->name('spend-controls.update');
        Route::post('workspaces/{workspace}/throttle', [WorkspaceThrottleController::class, 'store'])->whereUuid('workspace')->name('workspaces.throttle');
        Route::delete('workspaces/{workspace}/throttle', [WorkspaceThrottleController::class, 'destroy'])->whereUuid('workspace')->name('workspaces.unthrottle');
    });
});
