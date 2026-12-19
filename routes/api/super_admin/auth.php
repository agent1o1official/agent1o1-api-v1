<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Auth\LoginController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\LoginEventController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\LogoutAllController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\LogoutController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\MeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\PasswordController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\RecoveryCodeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\SessionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\TokenRefreshController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Auth\TwoFactorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin Authentication
|--------------------------------------------------------------------------
|
| Signing in with a password and a two-factor code, refreshing tokens,
| setting up two-factor, and managing sessions. Until two-factor is set up
| an account only reaches the `$authenticated` routes.
|
*/

/** @var list<string> $authenticated */
/** @var list<string> $full */
Route::prefix('auth')->as('auth.')->group(function () use ($authenticated, $full): void {
    Route::middleware('throttle:super-admin-auth')->group(function (): void {
        Route::post('login', [LoginController::class, 'store'])->name('login');
        Route::post('2fa/verify', [TwoFactorChallengeController::class, 'store'])->name('2fa.verify');
        Route::post('refresh', [TokenRefreshController::class, 'store'])->name('refresh');
    });

    Route::middleware($authenticated)->group(function (): void {
        Route::get('me', [MeController::class, 'index'])->name('me');
        Route::post('logout', [LogoutController::class, 'store'])->name('logout');
        Route::post('logout-all', [LogoutAllController::class, 'store'])->name('logout-all');
        Route::post('change-password', [PasswordController::class, 'store'])->name('change-password');
        Route::post('2fa/enable', [TwoFactorController::class, 'store'])->name('2fa.enable');
        Route::post('2fa/confirm', [TwoFactorController::class, 'update'])->name('2fa.confirm');
    });

    Route::middleware($full)->group(function (): void {
        Route::post('2fa/recovery-codes/regenerate', [RecoveryCodeController::class, 'store'])->middleware('throttle:super-admin-sensitive')->name('2fa.recovery-codes.regenerate');
        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions/{token}', [SessionController::class, 'destroy'])->whereUuid('token')->name('sessions.destroy');
        Route::get('events', [LoginEventController::class, 'index'])->name('events.index');
    });
});
