<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Auth\AuthEventController;
use App\Http\Controllers\Api\Internal\V1\Auth\AvatarController;
use App\Http\Controllers\Api\Internal\V1\Auth\ChangePasswordController;
use App\Http\Controllers\Api\Internal\V1\Auth\ConfirmationCodeController;
use App\Http\Controllers\Api\Internal\V1\Auth\ConfirmEmailChangeController;
use App\Http\Controllers\Api\Internal\V1\Auth\DataExportController;
use App\Http\Controllers\Api\Internal\V1\Auth\DeletionBlockerController;
use App\Http\Controllers\Api\Internal\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\Internal\V1\Auth\LoginController;
use App\Http\Controllers\Api\Internal\V1\Auth\LogoutController;
use App\Http\Controllers\Api\Internal\V1\Auth\LogoutEverywhereController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingCompletionController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingDiscoveryController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingInviteController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingPlanController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingRoleController;
use App\Http\Controllers\Api\Internal\V1\Auth\OnboardingStepController;
use App\Http\Controllers\Api\Internal\V1\Auth\PendingEmailController;
use App\Http\Controllers\Api\Internal\V1\Auth\ProfileController;
use App\Http\Controllers\Api\Internal\V1\Auth\PublicAvatarController;
use App\Http\Controllers\Api\Internal\V1\Auth\RecoveryCodeController;
use App\Http\Controllers\Api\Internal\V1\Auth\RefreshTokenController;
use App\Http\Controllers\Api\Internal\V1\Auth\RegisterController;
use App\Http\Controllers\Api\Internal\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\Internal\V1\Auth\SessionController;
use App\Http\Controllers\Api\Internal\V1\Auth\SocialExchangeController;
use App\Http\Controllers\Api\Internal\V1\Auth\SocialLoginController;
use App\Http\Controllers\Api\Internal\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\Internal\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\Internal\V1\Auth\VerificationEmailController;
use App\Http\Controllers\Api\Internal\V1\Auth\VerifyEmailController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
|
| Registering, signing in, refreshing tokens, password resets, social
| sign-in and the email links. Signed-in members also manage their
| password, sessions and two-factor authentication here. The `social`
| callback also accepts POST, for popup-based OAuth flows.
|
*/

Route::prefix('auth')->as('auth.')->middleware('throttle:auth')->group(function (): void {
    Route::post('register', [RegisterController::class, 'store'])->name('register');
    Route::post('login', [LoginController::class, 'store'])->name('login');
    Route::post('refresh', [RefreshTokenController::class, 'store'])->name('refresh');
    Route::post('forgot-password', [ForgotPasswordController::class, 'store'])->name('forgot-password');
    Route::post('reset-password', [ResetPasswordController::class, 'store'])->name('reset-password');
    Route::get('social/{provider}/redirect', [SocialLoginController::class, 'create'])->whereIn('provider', ['google', 'github'])->name('social.redirect');
    Route::match(['GET', 'POST'], 'social/{provider}/callback', [SocialLoginController::class, 'store'])->whereIn('provider', ['google', 'github'])->name('social.callback');
    Route::post('social/exchange', [SocialExchangeController::class, 'store'])->name('social.exchange');
    Route::post('2fa/verify', [TwoFactorChallengeController::class, 'store'])->name('2fa.verify');

    Route::get('verify-email/{id}/{hash}', [VerifyEmailController::class, 'show'])->whereUuid('id')->name('verify-email');
    Route::get('confirm-email-change/{id}/{hash}', [ConfirmEmailChangeController::class, 'show'])->whereUuid('id')->name('confirm-email-change');

    Route::middleware('auth:api')->group(function (): void {
        Route::post('logout', [LogoutController::class, 'store'])->name('logout');
        Route::post('logout-all', [LogoutEverywhereController::class, 'store'])->name('logout-all');
        Route::post('change-password', [ChangePasswordController::class, 'store'])->name('change-password');
        Route::post('resend-verification', [VerificationEmailController::class, 'store'])->name('resend-verification');
        Route::get('events', [AuthEventController::class, 'index'])->name('events.index');
        Route::get('sessions', [SessionController::class, 'index'])->name('sessions.index');
        Route::delete('sessions/{tokenId}', [SessionController::class, 'destroy'])->name('sessions.destroy');

        Route::prefix('2fa')->as('2fa.')->group(function (): void {
            Route::post('enable', [TwoFactorController::class, 'store'])->name('enable');
            Route::post('confirm', [TwoFactorController::class, 'update'])->name('confirm');
            Route::post('disable', [TwoFactorController::class, 'destroy'])->name('disable');
            Route::get('recovery-codes', [RecoveryCodeController::class, 'index'])->name('recovery-codes');
            Route::post('recovery-codes/regenerate', [RecoveryCodeController::class, 'store'])->name('recovery-codes.regenerate');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Profile
|--------------------------------------------------------------------------
|
| The signed-in member's profile, avatar, pending email change, data
| exports, account deletion and onboarding state.
|
*/

Route::prefix('user')->as('user.')->middleware('auth:api')->group(function (): void {
    Route::get('/', [ProfileController::class, 'show'])->name('show');
    Route::patch('/', [ProfileController::class, 'update'])->middleware('throttle:10,1,profile')->name('update');
    Route::delete('/', [ProfileController::class, 'destroy'])->middleware('throttle:5,1,account-delete')->name('destroy');
    Route::post('confirmation-code', [ConfirmationCodeController::class, 'store'])->middleware('throttle:3,10,confirmation-code')->name('confirmation-code');
    Route::delete('pending-email', [PendingEmailController::class, 'destroy'])->name('pending-email.destroy');
    Route::post('avatar', [AvatarController::class, 'store'])->middleware('throttle:10,1,avatar')->name('avatar.store');
    Route::delete('avatar', [AvatarController::class, 'destroy'])->name('avatar.destroy');
    Route::get('data-exports', [DataExportController::class, 'index'])->name('data-exports.index');
    Route::post('data-exports', [DataExportController::class, 'store'])->middleware('throttle:5,60,data-export')->name('data-exports.store');
    Route::get('data-exports/{export}/download', [DataExportController::class, 'show'])->whereUuid('export')->middleware('throttle:20,1,data-export-download')->name('data-exports.download');
    Route::get('deletion-blockers', [DeletionBlockerController::class, 'index'])->name('deletion-blockers');
    Route::get('onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('dismiss-onboarding', [OnboardingController::class, 'destroy'])->name('onboarding.dismiss');
});

/*
|--------------------------------------------------------------------------
| Onboarding
|--------------------------------------------------------------------------
|
| The steps of the onboarding flow, from choosing a role and plan to
| inviting the team.
|
*/

Route::prefix('onboarding')->as('onboarding.')->middleware('auth:api')->group(function (): void {
    Route::post('continue', [OnboardingStepController::class, 'store'])->name('continue');
    Route::post('skip', [OnboardingStepController::class, 'destroy'])->name('skip');
    Route::post('role', [OnboardingRoleController::class, 'store'])->name('role');
    Route::post('plan', [OnboardingPlanController::class, 'store'])->name('plan');
    Route::post('invite-team', [OnboardingInviteController::class, 'store'])->middleware('throttle:10,1,invitations')->name('invite-team');
    Route::post('discovery', [OnboardingDiscoveryController::class, 'store'])->name('discovery');
    Route::post('complete', [OnboardingCompletionController::class, 'store'])->name('complete');
});

/*
|--------------------------------------------------------------------------
| Public Avatars
|--------------------------------------------------------------------------
|
| Profile pictures, served without a sign-in because an <img> tag cannot
| send a bearer token. File names are random, so they can't be guessed.
|
*/

Route::get('public/avatars/{file}', [PublicAvatarController::class, 'show'])->where('file', '[0-9a-f-]{36}\.(jpg|jpeg|png|webp|gif)')->middleware('throttle:120,1')->name('avatars.show');
