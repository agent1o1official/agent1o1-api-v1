<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Models\AiEndpointController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\AiProviderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\AiProviderPauseController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\ModelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\ModelPriceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\ModelRouteController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\ModelUsageController;
use Illuminate\Support\Facades\Route;

/** @var list<string> $full */
Route::prefix('models')->as('models.')->middleware($full)->group(function (): void {
    Route::middleware('super-admin.can:models.view')->group(function (): void {
        Route::get('/', [ModelController::class, 'index'])->name('index');
        Route::get('usage', [ModelUsageController::class, 'index'])->name('usage');
        Route::get('prices', [ModelPriceController::class, 'index'])->name('prices.index');
        Route::get('endpoints', [AiEndpointController::class, 'index'])->name('endpoints.index');
        Route::get('providers', [AiProviderController::class, 'index'])->name('providers.index');
        Route::get('{model}', [ModelController::class, 'show'])->whereUuid('model')->name('show');
    });

    Route::middleware('super-admin.can:models.manage')->group(function (): void {
        Route::post('/', [ModelController::class, 'store'])->name('store');
        Route::patch('{model}', [ModelController::class, 'update'])->whereUuid('model')->name('update');
        Route::post('{model}/routes', [ModelRouteController::class, 'store'])->whereUuid('model')->name('routes.store');
        Route::patch('routes/{route}', [ModelRouteController::class, 'update'])->whereUuid('route')->name('routes.update');
        Route::delete('routes/{route}', [ModelRouteController::class, 'destroy'])->whereUuid('route')->name('routes.destroy');
        Route::post('endpoints', [AiEndpointController::class, 'store'])->name('endpoints.store');
        Route::patch('endpoints/{endpoint}', [AiEndpointController::class, 'update'])->whereUuid('endpoint')->name('endpoints.update');
        Route::delete('endpoints/{endpoint}', [AiEndpointController::class, 'destroy'])->whereUuid('endpoint')->name('endpoints.destroy');
        Route::patch('providers/{provider}', [AiProviderController::class, 'update'])->where('provider', '[a-z0-9_-]+')->name('providers.update');
        Route::post('providers/{provider}/pause', [AiProviderPauseController::class, 'store'])->where('provider', '[a-z0-9_-]+')->name('providers.pause');
        Route::delete('providers/{provider}/pause', [AiProviderPauseController::class, 'destroy'])->where('provider', '[a-z0-9_-]+')->name('providers.resume');
    });

    Route::middleware(['super-admin.can:models.prices', 'throttle:super-admin-sensitive'])->group(function (): void {
        Route::post('prices', [ModelPriceController::class, 'store'])->name('prices.store');
        Route::post('prices/{price}/verify', [ModelPriceController::class, 'update'])->whereUuid('price')->name('prices.verify');
        Route::delete('prices/{price}', [ModelPriceController::class, 'destroy'])->whereUuid('price')->name('prices.destroy');
    });
});
