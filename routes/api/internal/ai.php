<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Ai\ModelCatalogController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:api')->group(function (): void {
    Route::get('model-catalog', [ModelCatalogController::class, 'index'])->name('model-catalog.index');
});
