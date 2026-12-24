<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Ai\AiKeyPolicyController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiKeyPolicyPreviewController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderConnectController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderCredentialCheckController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderCredentialController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderCredentialDefaultController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderCredentialRestoreController;
use App\Http\Controllers\Api\Internal\V1\Ai\AiProviderCredentialUsageController;
use App\Http\Controllers\Api\Internal\V1\Ai\ModelCatalogController;
use App\Http\Controllers\Api\Internal\V1\Ai\ModelTrialController;
use App\Http\Controllers\Api\Internal\V1\Ai\WorkspaceModelPreferenceController;
use App\Http\Controllers\Api\Internal\V1\Ai\WorkspaceModelSettingsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Model Catalog and Provider Connections
|--------------------------------------------------------------------------
|
| The model catalog, and finishing a one-click provider connection. These
| are not workspace-scoped: the connection's `state` says which workspace
| it belongs to.
|
*/

Route::middleware('auth:api')->group(function (): void {
    Route::get('model-catalog', [ModelCatalogController::class, 'index'])->name('model-catalog.index');
    Route::post('ai-providers/connect/complete', [AiProviderConnectController::class, 'update'])->middleware('throttle:ai-credential-checks')->name('ai-providers.connect.complete');
});

/*
|--------------------------------------------------------------------------
| Workspace AI Settings
|--------------------------------------------------------------------------
|
| A workspace's model settings and preferences, model trials, its own
| provider keys and the policy on using them.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->group(function (): void {
    Route::get('model-settings', [WorkspaceModelSettingsController::class, 'show'])->name('model-settings.show');
    Route::put('model-settings', [WorkspaceModelSettingsController::class, 'update'])->name('model-settings.update');
    Route::put('model-preferences/{modelCatalogId}', [WorkspaceModelPreferenceController::class, 'update'])->whereUuid('modelCatalogId')->name('model-preferences.update');
    Route::delete('model-preferences/{modelCatalogId}', [WorkspaceModelPreferenceController::class, 'destroy'])->whereUuid('modelCatalogId')->name('model-preferences.destroy');
    Route::post('model-catalog/{slug}/try', ModelTrialController::class)->middleware('throttle:model-trials')->name('model-catalog.try');
    Route::get('ai-providers', [AiProviderController::class, 'index'])->name('ai-providers.index');
    Route::post('ai-providers/{provider}/connect', [AiProviderConnectController::class, 'store'])->middleware('throttle:ai-credential-checks')->name('ai-providers.connect');
    Route::get('ai-key-policy', [AiKeyPolicyController::class, 'show'])->name('ai-key-policy.show');
    Route::put('ai-key-policy', [AiKeyPolicyController::class, 'update'])->name('ai-key-policy.update');
    Route::post('ai-key-policy/preview', [AiKeyPolicyPreviewController::class, 'store'])->name('ai-key-policy.preview');

    Route::prefix('ai-provider-credentials')->as('ai-provider-credentials.')->group(function (): void {
        Route::get('/', [AiProviderCredentialController::class, 'index'])->name('index');
        Route::post('/', [AiProviderCredentialController::class, 'store'])->middleware('throttle:ai-credential-checks')->name('store');
        Route::patch('{aiProviderCredential}', [AiProviderCredentialController::class, 'update'])->whereUuid('aiProviderCredential')->middleware('throttle:ai-credential-checks')->name('update');
        Route::delete('{aiProviderCredential}', [AiProviderCredentialController::class, 'destroy'])->whereUuid('aiProviderCredential')->name('destroy');
        Route::get('{aiProviderCredential}/usage', [AiProviderCredentialUsageController::class, 'index'])->whereUuid('aiProviderCredential')->name('usage');
        Route::post('{aiProviderCredential}/restore', [AiProviderCredentialRestoreController::class, 'store'])->whereUuid('aiProviderCredential')->withTrashed()->name('restore');
        Route::post('{aiProviderCredential}/default', [AiProviderCredentialDefaultController::class, 'store'])->whereUuid('aiProviderCredential')->name('set-default');
        Route::post('{aiProviderCredential}/validate', [AiProviderCredentialCheckController::class, 'store'])->whereUuid('aiProviderCredential')->middleware('throttle:ai-credential-checks')->name('validate');
    });
});
