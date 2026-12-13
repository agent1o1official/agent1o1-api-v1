<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\AiCallController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\CustomerEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\EconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\ForecastController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\PlanEconomicsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RecommendationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Intelligence\RiskController;
use Illuminate\Support\Facades\Route;

/** @var list<string> $full */
Route::prefix('intelligence')->as('intelligence.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:revenue.view')->group(function (): void {
        Route::get('economics', [EconomicsController::class, 'index'])->name('economics');
        Route::get('economics/customers', [CustomerEconomicsController::class, 'index'])->name('economics.customers');
        Route::get('economics/plans', [PlanEconomicsController::class, 'index'])->name('economics.plans');
        Route::get('forecasts/{kind}', [ForecastController::class, 'show'])->whereIn('kind', ['revenue', 'spend', 'credit-run-out'])->name('forecasts');
        Route::get('risks/{list}', [RiskController::class, 'show'])->whereIn('list', ['margin-at-risk', 'churn', 'upgrade'])->name('risks');
        Route::get('recommendations', [RecommendationController::class, 'index'])->name('recommendations.index');
    });

    Route::middleware('super-admin.can:pricing.manage')->group(function (): void {
        Route::post('recommendations/refresh', [RecommendationController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('recommendations.refresh');
        Route::patch('recommendations/{recommendation}', [RecommendationController::class, 'update'])->whereUuid('recommendation')->name('recommendations.update');
    });

    Route::middleware('super-admin.can:models.view')->group(function (): void {
        Route::get('calls', [AiCallController::class, 'index'])->name('calls');
        Route::get('traces/{traceId}', [AiCallController::class, 'show'])->where('traceId', '[A-Za-z0-9-]{1,64}')->name('traces.show');
    });
});
