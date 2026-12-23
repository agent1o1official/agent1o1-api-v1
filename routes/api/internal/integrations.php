<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Integrations\ConnectorController;
use App\Http\Controllers\Api\Internal\V1\Integrations\ConnectorCredentialController;
use App\Http\Controllers\Api\Internal\V1\Integrations\ConnectorUsageController;
use App\Http\Controllers\Api\Internal\V1\Integrations\CredentialTestController;
use App\Http\Controllers\Api\Internal\V1\Integrations\CredentialUsageController;
use App\Http\Controllers\Api\Internal\V1\Integrations\DefaultCredentialController;
use App\Http\Controllers\Api\Internal\V1\Integrations\OAuthConnectionController;
use App\Http\Controllers\Api\Internal\V1\Integrations\SecretController;
use App\Http\Controllers\Api\Internal\V1\Integrations\SecretUsageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Connectors
|--------------------------------------------------------------------------
|
| The connector catalog, and finishing an OAuth connection. Not
| workspace-scoped: the OAuth `state` says which workspace it belongs to.
|
*/

Route::middleware('auth:api')->group(function (): void {
    Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
    Route::get('connectors/{connector}', [ConnectorController::class, 'show'])->whereUuid('connector')->name('connectors.show');
    Route::post('connector-credentials/oauth/complete', [OAuthConnectionController::class, 'update'])->middleware('throttle:60,1')->name('connector-credentials.oauth.complete');
});

/*
|--------------------------------------------------------------------------
| Credentials and Secrets
|--------------------------------------------------------------------------
|
| A workspace's connector credentials (connecting, testing, choosing the
| default and seeing where each is used), what uses an app, and its secrets.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->group(function (): void {
    Route::get('connectors/{connector}/usage', [ConnectorUsageController::class, 'index'])->whereUuid('connector')->name('connectors.usage');

    Route::prefix('connector-credentials')->as('connector-credentials.')->group(function (): void {
        Route::post('oauth/initiate', [OAuthConnectionController::class, 'store'])->name('oauth.initiate');
        Route::get('/', [ConnectorCredentialController::class, 'index'])->name('index');
        Route::post('/', [ConnectorCredentialController::class, 'store'])->name('store');
        Route::get('{connectorCredential}', [ConnectorCredentialController::class, 'show'])->whereUuid('connectorCredential')->name('show');
        Route::patch('{connectorCredential}', [ConnectorCredentialController::class, 'update'])->whereUuid('connectorCredential')->name('update');
        Route::delete('{connectorCredential}', [ConnectorCredentialController::class, 'destroy'])->whereUuid('connectorCredential')->name('destroy');
        Route::get('{connectorCredential}/usage', [CredentialUsageController::class, 'index'])->whereUuid('connectorCredential')->name('usage');
        Route::post('{connectorCredential}/default', [DefaultCredentialController::class, 'store'])->whereUuid('connectorCredential')->name('set-default');
        Route::post('{connectorCredential}/test', [CredentialTestController::class, 'store'])->whereUuid('connectorCredential')->middleware('throttle:connector-tests')->name('test');
    });

    Route::prefix('secrets')->as('secrets.')->group(function (): void {
        Route::get('/', [SecretController::class, 'index'])->name('index');
        Route::post('/', [SecretController::class, 'store'])->name('store');
        Route::get('{secret}', [SecretController::class, 'show'])->whereUuid('secret')->name('show');
        Route::patch('{secret}', [SecretController::class, 'update'])->whereUuid('secret')->name('update');
        Route::delete('{secret}', [SecretController::class, 'destroy'])->whereUuid('secret')->name('destroy');
        Route::get('{secret}/usage', [SecretUsageController::class, 'index'])->whereUuid('secret')->name('usage');
    });
});
