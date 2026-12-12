<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Auth\AuthEventController;
use App\Http\Controllers\Api\Internal\V1\Auth\LoginController;
use App\Http\Controllers\Api\Internal\V1\Auth\LogoutController;
use App\Http\Controllers\Api\Internal\V1\Auth\LogoutEverywhereController;
use App\Http\Controllers\Api\Internal\V1\Auth\RefreshTokenController;
use App\Http\Controllers\Api\Internal\V1\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->as('auth.')->middleware('throttle:auth')->group(function (): void {
    Route::post('register', [RegisterController::class, 'store'])->name('register');
    Route::post('login', [LoginController::class, 'store'])->name('login');
    Route::post('refresh', [RefreshTokenController::class, 'store'])->name('refresh');

    Route::middleware('auth:api')->group(function (): void {
        Route::post('logout', [LogoutController::class, 'store'])->name('logout');
        Route::post('logout-all', [LogoutEverywhereController::class, 'store'])->name('logout-all');
        Route::get('events', [AuthEventController::class, 'index'])->name('events.index');
    });
});
