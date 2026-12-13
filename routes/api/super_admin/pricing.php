<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\CreditPackController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanActivationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanArchiveController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanCopyController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanOrderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanPreviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanPriceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanSubscriberController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PlanSyncController;
use App\Http\Controllers\Api\SuperAdmin\V1\Pricing\PricingChangeController;
use Illuminate\Support\Facades\Route;

/** @var list<string> $full */
$moving = ['throttle:super-admin-sensitive', 'super-admin.idempotent'];

Route::prefix('pricing')->as('pricing.')->middleware($full)->group(function () use ($moving): void {
    Route::middleware('super-admin.can:pricing.view')->group(function (): void {
        Route::get('changes', [PricingChangeController::class, 'index'])->name('changes');
        Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('plans/{plan}', [PlanController::class, 'show'])->whereUuid('plan')->name('plans.show');
        Route::get('plans/{plan}/subscribers', [PlanSubscriberController::class, 'index'])->whereUuid('plan')->name('plans.subscribers');
        Route::post('plans/{plan}/preview', [PlanPreviewController::class, 'store'])->whereUuid('plan')->name('plans.preview');
        Route::get('packs', [CreditPackController::class, 'index'])->name('packs.index');
    });

    Route::middleware('super-admin.can:pricing.manage')->group(function () use ($moving): void {
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/order', [PlanOrderController::class, 'update'])->name('plans.order');
        Route::patch('plans/{plan}', [PlanController::class, 'update'])->whereUuid('plan')->name('plans.update');
        Route::post('plans/{plan}/duplicate', [PlanCopyController::class, 'store'])->whereUuid('plan')->name('plans.duplicate');

        Route::middleware($moving)->group(function (): void {
            Route::post('plans/{plan}/activate', [PlanActivationController::class, 'store'])->whereUuid('plan')->name('plans.activate');
            Route::post('plans/{plan}/deactivate', [PlanActivationController::class, 'destroy'])->whereUuid('plan')->name('plans.deactivate');
            Route::post('plans/{plan}/archive', [PlanArchiveController::class, 'store'])->whereUuid('plan')->name('plans.archive');
            Route::post('plans/{plan}/restore', [PlanArchiveController::class, 'destroy'])->whereUuid('plan')->name('plans.restore');
            Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->whereUuid('plan')->name('plans.destroy');
        });
    });

    Route::middleware(['super-admin.can:pricing.prices', ...$moving])->group(function (): void {
        Route::put('plans/{plan}/prices', [PlanPriceController::class, 'update'])->whereUuid('plan')->name('plans.prices.update');
        Route::post('plans/{plan}/sync/{gateway}', [PlanSyncController::class, 'store'])->whereUuid('plan')->whereIn('gateway', ['stripe', 'razorpay'])->name('plans.sync');
        Route::post('packs', [CreditPackController::class, 'store'])->name('packs.store');
        Route::patch('packs/{pack}', [CreditPackController::class, 'update'])->whereUuid('pack')->name('packs.update');
        Route::delete('packs/{pack}', [CreditPackController::class, 'destroy'])->whereUuid('pack')->name('packs.destroy');
    });
});
