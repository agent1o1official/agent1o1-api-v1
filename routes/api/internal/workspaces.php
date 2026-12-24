<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Auth\ApiKeyController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\AcceptInvitationController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\AuditLogController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\CurrentWorkspaceController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\InvitationController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\LeaveWorkspaceController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\MemberController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\TimezoneController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\TransferOwnershipController;
use App\Http\Controllers\Api\Internal\V1\Workspaces\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Workspaces
|--------------------------------------------------------------------------
|
| The signed-in member's workspaces: creating and switching, members,
| invitations, audit logs and API keys. API keys only exist while the
| public API is switched on.
|
*/

Route::middleware('auth:api')->group(function (): void {
    Route::post('user/switch-workspace', [CurrentWorkspaceController::class, 'store'])->name('user.switch-workspace');
    Route::get('timezones', [TimezoneController::class, 'index'])->name('timezones');

    Route::prefix('workspaces')->as('workspaces.')->group(function (): void {
        Route::get('/', [WorkspaceController::class, 'index'])->name('index');
        Route::post('/', [WorkspaceController::class, 'store'])->name('store');
        Route::post('invitations/accept', [AcceptInvitationController::class, 'store'])->name('invitations.accept');

        Route::prefix('{workspace}')->whereUuid('workspace')->middleware('workspace.member')->scopeBindings()->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'show'])->name('show');
            Route::patch('/', [WorkspaceController::class, 'update'])->name('update');
            Route::delete('/', [WorkspaceController::class, 'destroy'])->name('destroy');

            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::patch('members/{member}', [MemberController::class, 'update'])->whereUuid('member')->name('members.update');
            Route::delete('members/{member}', [MemberController::class, 'destroy'])->whereUuid('member')->name('members.destroy');
            Route::post('leave', [LeaveWorkspaceController::class, 'store'])->name('leave');
            Route::post('transfer-ownership', [TransferOwnershipController::class, 'store'])->middleware('throttle:5,1,transfer-ownership')->name('transfer-ownership');

            Route::prefix('api-keys')->as('api-keys.')->middleware('public-api.enabled')->group(function (): void {
                Route::get('/', [ApiKeyController::class, 'index'])->name('index');
                Route::post('/', [ApiKeyController::class, 'store'])->name('store');
                Route::delete('{apiKey}', [ApiKeyController::class, 'destroy'])->whereUuid('apiKey')->name('destroy');
            });

            Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

            Route::get('invitations', [InvitationController::class, 'index'])->name('invitations.index');
            Route::post('invitations', [InvitationController::class, 'store'])->middleware('throttle:20,1,invitations')->name('invitations.store');
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereUuid('invitation')->name('invitations.destroy');
        });
    });
});
