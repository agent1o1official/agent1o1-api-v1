<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryCompareController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryCompareMakeFirstController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryGoLiveGoLiveController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryGoLiveReplaceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryGoLiveReplacementsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryImportController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryImportPreviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryLaunchController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryModelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryModelFacetsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryModelIgnoreController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryModelUnignoreController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryPriceChangeAcknowledgeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryPriceChangeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryProviderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryRuleController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryRuleDeleteFilterController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryRuleFiltersController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryRuleRunController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoveryRuleSaveFilterController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoverySyncController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoverySyncSyncAllController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\Discovery\DiscoverySyncSyncProviderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminEndpointController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminEndpointTestController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightByokController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightDailyUsageController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightHealthController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightMarginsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightProvidersController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightTopSpendersController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelInsightUsageController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelLifecycleDeprecateController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelLifecycleImpactController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelLifecycleRestoreController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelLifecycleRetireController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelPriceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelPriceReadinessController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelPriceUpsertController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelPriceVerifyController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelPriceVersionsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelRouteController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelRouteReorderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminModelRouteTestController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderClearConnectCredentialsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderImpactController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderPauseController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderResumeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Models\SuperAdminProviderSetConnectCredentialsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AI Models
|--------------------------------------------------------------------------
|
| The model catalog behind every AI call: models, routes and providers,
| discovery from provider lists, testing a route, and model prices.
|
*/

/** @var list<string> $full */
Route::prefix('models')->as('models.')->group(function () use ($full): void {
    Route::middleware([...$full, 'super-admin.can:models.view'])->group(function (): void {
        Route::prefix('discovery')->as('discovery.')->group(function (): void {
            Route::get('providers', [DiscoveryProviderController::class, 'index'])->name('providers');
            Route::get('models', [DiscoveryModelController::class, 'index'])->name('index');
            Route::get('models/{providerModel}', [DiscoveryModelController::class, 'show'])->whereUuid('providerModel')->name('show');
            Route::get('facets', [DiscoveryModelFacetsController::class, 'index'])->name('facets');
            Route::get('syncs', [DiscoverySyncController::class, 'index'])->name('syncs');
            Route::get('imports', [DiscoveryImportController::class, 'index'])->name('imports.index');
            Route::get('imports/{import}', [DiscoveryImportController::class, 'show'])->whereUuid('import')->name('imports.show');
            Route::get('price-changes', [DiscoveryPriceChangeController::class, 'index'])->name('price-changes.index');
            Route::get('compare', [DiscoveryCompareController::class, 'show'])->name('compare');
            Route::get('models/{providerModel}/replacements', [DiscoveryGoLiveReplacementsController::class, 'index'])->whereUuid('providerModel')->name('replacements');
            Route::get('launches', [DiscoveryLaunchController::class, 'index'])->name('launches');
            Route::get('rules', [DiscoveryRuleController::class, 'index'])->name('rules.index');
            Route::get('saved-filters', [DiscoveryRuleFiltersController::class, 'index'])->name('saved-filters.index');
            Route::post('saved-filters', [DiscoveryRuleSaveFilterController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('saved-filters.store');
            Route::delete('saved-filters/{filter}', [DiscoveryRuleDeleteFilterController::class, 'destroy'])->middleware('throttle:super-admin-sensitive')->whereUuid('filter')->name('saved-filters.destroy');
        });

        Route::get('/', [SuperAdminModelController::class, 'index'])->name('index');
        Route::get('health', [SuperAdminModelInsightHealthController::class, 'index'])->name('health');
        Route::get('providers', [SuperAdminModelInsightProvidersController::class, 'index'])->name('providers');
        Route::get('providers/{provider}/impact', [SuperAdminProviderImpactController::class, 'index'])->where('provider', '[A-Za-z0-9._-]+')->name('providers.impact');
        Route::get('byok', [SuperAdminModelInsightByokController::class, 'index'])->name('byok');
        Route::get('usage', [SuperAdminModelInsightUsageController::class, 'index'])->name('usage');
        Route::get('usage/workspaces', [SuperAdminModelInsightTopSpendersController::class, 'index'])->name('usage.workspaces');
        Route::get('usage/daily', [SuperAdminModelInsightDailyUsageController::class, 'index'])->name('usage.daily');
        Route::get('margins', [SuperAdminModelInsightMarginsController::class, 'index'])->name('margins');
        Route::get('prices', [SuperAdminModelPriceController::class, 'index'])->name('prices.index');
        Route::get('prices/readiness', [SuperAdminModelPriceReadinessController::class, 'index'])->name('prices.readiness');
        Route::get('prices/{price}/versions', [SuperAdminModelPriceVersionsController::class, 'index'])->whereUuid('price')->name('prices.versions');
        Route::get('{model}', [SuperAdminModelController::class, 'show'])->whereUuid('model')->name('show');
        Route::get('{model}/retirement-impact', [SuperAdminModelLifecycleImpactController::class, 'index'])->whereUuid('model')->name('impact');
    });

    Route::middleware([...$full, 'super-admin.can:models.manage'])->group(function (): void {
        Route::prefix('discovery')->as('discovery.')->middleware('throttle:super-admin-sensitive')->group(function (): void {
            Route::post('sync', [DiscoverySyncSyncAllController::class, 'store'])->name('sync');
            Route::post('providers/{provider}/sync', [DiscoverySyncSyncProviderController::class, 'store'])->where('provider', '[A-Za-z0-9._-]+')->name('providers.sync');
            Route::post('import/preview', [DiscoveryImportPreviewController::class, 'store'])->name('import.preview');
            Route::post('import', [DiscoveryImportController::class, 'store'])->name('import');
            Route::post('ignore', [DiscoveryModelIgnoreController::class, 'store'])->name('ignore');
            Route::post('unignore', [DiscoveryModelUnignoreController::class, 'store'])->name('unignore');
            Route::post('go-live', [DiscoveryGoLiveGoLiveController::class, 'store'])->name('go-live');
            Route::post('models/{providerModel}/replace', [DiscoveryGoLiveReplaceController::class, 'store'])->whereUuid('providerModel')->name('replace');
            Route::post('compare/make-first', [DiscoveryCompareMakeFirstController::class, 'store'])->name('compare.make-first');
            Route::post('price-changes/acknowledge', [DiscoveryPriceChangeAcknowledgeController::class, 'store'])->name('price-changes.acknowledge');
            Route::post('rules', [DiscoveryRuleController::class, 'store'])->name('rules.store');
            Route::patch('rules/{rule}', [DiscoveryRuleController::class, 'update'])->whereUuid('rule')->name('rules.update');
            Route::delete('rules/{rule}', [DiscoveryRuleController::class, 'destroy'])->whereUuid('rule')->name('rules.destroy');
            Route::post('rules/{rule}/run', [DiscoveryRuleRunController::class, 'store'])->whereUuid('rule')->name('rules.run');
        });

        Route::get('endpoints', [SuperAdminEndpointController::class, 'index'])->name('endpoints.index');
        Route::post('endpoints', [SuperAdminEndpointController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('endpoints.store');
        Route::patch('endpoints/{endpoint}', [SuperAdminEndpointController::class, 'update'])->middleware('throttle:super-admin-sensitive')->whereUuid('endpoint')->name('endpoints.update');
        Route::delete('endpoints/{endpoint}', [SuperAdminEndpointController::class, 'destroy'])->middleware('throttle:super-admin-sensitive')->whereUuid('endpoint')->name('endpoints.destroy');
        Route::post('endpoints/{endpoint}/test', [SuperAdminEndpointTestController::class, 'store'])->middleware('throttle:super-admin-sensitive')->whereUuid('endpoint')->name('endpoints.test');

        Route::post('providers/{provider}/pause', [SuperAdminProviderPauseController::class, 'store'])->middleware('throttle:super-admin-sensitive')->where('provider', '[A-Za-z0-9._-]+')->name('providers.pause');
        Route::post('providers/{provider}/resume', [SuperAdminProviderResumeController::class, 'store'])->middleware('throttle:super-admin-sensitive')->where('provider', '[A-Za-z0-9._-]+')->name('providers.resume');
        Route::patch('providers/{provider}', [SuperAdminProviderController::class, 'update'])->middleware('throttle:super-admin-sensitive')->where('provider', '[A-Za-z0-9._-]+')->name('providers.update');
        Route::put('providers/{provider}/connect-credentials', [SuperAdminProviderSetConnectCredentialsController::class, 'update'])->middleware('throttle:super-admin-sensitive')->where('provider', '[A-Za-z0-9._-]+')->name('providers.connect-credentials.update');
        Route::delete('providers/{provider}/connect-credentials', [SuperAdminProviderClearConnectCredentialsController::class, 'destroy'])->middleware('throttle:super-admin-sensitive')->where('provider', '[A-Za-z0-9._-]+')->name('providers.connect-credentials.destroy');

        Route::post('/', [SuperAdminModelController::class, 'store'])->name('store');
        Route::patch('{model}', [SuperAdminModelController::class, 'update'])->whereUuid('model')->name('update');

        Route::post('{model}/routes', [SuperAdminModelRouteController::class, 'store'])->whereUuid('model')->name('routes.store');
        Route::post('{model}/routes/reorder', [SuperAdminModelRouteReorderController::class, 'store'])->whereUuid('model')->name('routes.reorder');
        Route::patch('{model}/routes/{route}', [SuperAdminModelRouteController::class, 'update'])->whereUuid(['model', 'route'])->name('routes.update');
        Route::delete('{model}/routes/{route}', [SuperAdminModelRouteController::class, 'destroy'])->whereUuid(['model', 'route'])->name('routes.destroy');
        Route::post('{model}/routes/{route}/test', [SuperAdminModelRouteTestController::class, 'store'])
            ->middleware('throttle:super-admin-sensitive')
            ->whereUuid(['model', 'route'])
            ->name('routes.test');

        Route::post('{model}/deprecate', [SuperAdminModelLifecycleDeprecateController::class, 'store'])->whereUuid('model')->name('deprecate');
        Route::post('{model}/retire', [SuperAdminModelLifecycleRetireController::class, 'store'])->whereUuid('model')->name('retire');
        Route::post('{model}/restore', [SuperAdminModelLifecycleRestoreController::class, 'store'])->whereUuid('model')->name('restore');
    });

    Route::middleware([...$full, 'super-admin.can:models.prices'])->group(function (): void {
        Route::put('prices', [SuperAdminModelPriceUpsertController::class, 'update'])->name('prices.upsert');
        Route::post('prices/{price}/verify', [SuperAdminModelPriceVerifyController::class, 'store'])->whereUuid('price')->name('prices.verify');
        Route::delete('prices/{price}', [SuperAdminModelPriceController::class, 'destroy'])->whereUuid('price')->name('prices.destroy');
    });
});
