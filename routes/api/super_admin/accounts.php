<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminDisableController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminEnableController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminLoginEventController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminRoleController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminSessionRevokeController;
use App\Http\Controllers\Api\SuperAdmin\V1\Accounts\SuperAdminTwoFactorResetController;
use App\Http\Controllers\Api\SuperAdmin\V1\Audit\AuditIntegrityController;
use App\Http\Controllers\Api\SuperAdmin\V1\Audit\AuditLogController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super Admin Accounts
|--------------------------------------------------------------------------
|
| The Super Admin team's own accounts: roles, disabling, resetting
| two-factor and revoking sessions. Every change is throttled and
| idempotent.
|
*/

/** @var list<string> $full */
Route::middleware([...$full, 'super-admin.can:accounts.manage'])->prefix('accounts')->as('accounts.')->group(function (): void {
    Route::get('/', [SuperAdminController::class, 'index'])->name('index');
    Route::get('{account}', [SuperAdminController::class, 'show'])->whereUuid('account')->name('show');
    Route::get('{account}/login-events', [SuperAdminLoginEventController::class, 'index'])->whereUuid('account')->name('login-events');

    Route::middleware(['throttle:super-admin-sensitive', 'super-admin.idempotent'])->group(function (): void {
        Route::post('/', [SuperAdminController::class, 'store'])->name('store');
        Route::patch('{account}', [SuperAdminController::class, 'update'])->whereUuid('account')->name('update');
        Route::post('{account}/role', [SuperAdminRoleController::class, 'store'])->whereUuid('account')->name('role');
        Route::post('{account}/disable', [SuperAdminDisableController::class, 'store'])->whereUuid('account')->name('disable');
        Route::post('{account}/enable', [SuperAdminEnableController::class, 'store'])->whereUuid('account')->name('enable');
        Route::post('{account}/reset-2fa', [SuperAdminTwoFactorResetController::class, 'store'])->whereUuid('account')->name('reset-2fa');
        Route::post('{account}/revoke-sessions', [SuperAdminSessionRevokeController::class, 'store'])->whereUuid('account')->name('revoke-sessions');
    });
});

/*
|--------------------------------------------------------------------------
| Audit Log
|--------------------------------------------------------------------------
|
| The audit log of every Super Admin action, and the check that its hash
| chain hasn't been tampered with.
|
*/

Route::middleware([...$full, 'super-admin.can:audit.view'])->prefix('audit-log')->as('audit-log.')->group(function (): void {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('integrity', [AuditIntegrityController::class, 'index'])->name('integrity');
    Route::get('{log}', [AuditLogController::class, 'show'])->whereUuid('log')->name('show');
});
