<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Public\V1\Integrations\ConnectorController;
use App\Http\Controllers\Api\Public\V1\Integrations\ConnectorCredentialController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Connectors
|--------------------------------------------------------------------------
|
| The connector catalog and a workspace's connector credentials. Needs the
| `connectors:manage` scope.
|
*/

Route::middleware('api-key:connectors:manage')->group(function (): void {
    Route::get('connectors', [ConnectorController::class, 'index'])->name('connectors.index');
    Route::get('connector-credentials', [ConnectorCredentialController::class, 'index'])->name('connector-credentials.index');
    Route::post('connector-credentials', [ConnectorCredentialController::class, 'store'])->name('connector-credentials.store');
    Route::get('connector-credentials/{connectorCredential}', [ConnectorCredentialController::class, 'show'])->whereUuid('connectorCredential')->name('connector-credentials.show');
    Route::delete('connector-credentials/{connectorCredential}', [ConnectorCredentialController::class, 'destroy'])->whereUuid('connectorCredential')->name('connector-credentials.destroy');
});
