<?php

declare(strict_types=1);

use App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerNoteController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerOverviewController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerSearchController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerTagController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\CustomerTimelineController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunCancelController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunFailureController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunRetryController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunShareController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\RunStepController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\StatsController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\StatsSeriesController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\TopWorkspaceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserForceLogoutController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserRestoreController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserSignInController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserSuspensionController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\UserVerificationController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\WorkspaceController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\WorkspaceMemberController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\WorkspaceRestoreController;
use App\Http\Controllers\Api\SuperAdmin\V1\Customers\WorkspaceSuspensionController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Customers
|--------------------------------------------------------------------------
|
| Search, users, workspaces, a customer's overview, timeline and notes,
| runs and shared runs, and the platform stats. Suspending is throttled.
|
*/

/** @var list<string> $full */
Route::middleware($full)->group(function (): void {
    Route::get('search', [CustomerSearchController::class, 'index'])->name('search');

    Route::prefix('users')->as('users.')->group(function (): void {
        Route::middleware('super-admin.can:users.view')->group(function (): void {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::get('{user}', [UserController::class, 'show'])->whereUuid('user')->name('show');
            Route::get('{user}/sign-ins', [UserSignInController::class, 'index'])->whereUuid('user')->name('sign-ins');
        });

        Route::middleware(['super-admin.can:users.suspend', 'throttle:super-admin-sensitive'])->group(function (): void {
            Route::post('{user}/suspend', [UserSuspensionController::class, 'store'])->whereUuid('user')->name('suspend');
            Route::post('{user}/unsuspend', [UserRestoreController::class, 'store'])->whereUuid('user')->name('unsuspend');
            Route::post('{user}/resend-verification', [UserVerificationController::class, 'store'])->whereUuid('user')->name('resend-verification');
        });

        Route::post('{user}/force-logout', [UserForceLogoutController::class, 'store'])->middleware(['super-admin.can:users.force-logout', 'throttle:super-admin-sensitive'])->whereUuid('user')->name('force-logout');
    });

    Route::prefix('workspaces')->as('workspaces.')->group(function (): void {
        Route::middleware('super-admin.can:workspaces.view')->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'index'])->name('index');
            Route::get('{workspace}', [WorkspaceController::class, 'show'])->whereUuid('workspace')->name('show');
            Route::get('{workspace}/members', [WorkspaceMemberController::class, 'index'])->whereUuid('workspace')->name('members');
        });

        Route::middleware(['super-admin.can:workspaces.suspend', 'throttle:super-admin-sensitive'])->group(function (): void {
            Route::post('{workspace}/suspend', [WorkspaceSuspensionController::class, 'store'])->whereUuid('workspace')->name('suspend');
            Route::post('{workspace}/unsuspend', [WorkspaceRestoreController::class, 'store'])->whereUuid('workspace')->name('unsuspend');
            Route::delete('{workspace}/members/{member}', [WorkspaceMemberController::class, 'destroy'])->whereUuid(['workspace', 'member'])->name('members.destroy');
        });
    });

    Route::prefix('customers/{type}/{id}')->whereIn('type', ['user', 'workspace'])->whereUuid('id')->as('customers.')->group(function (): void {
        Route::get('overview', [CustomerOverviewController::class, 'show'])->name('overview');
        Route::get('timeline', [CustomerTimelineController::class, 'index'])->name('timeline');
        Route::get('notes', [CustomerNoteController::class, 'index'])->name('notes.index');
        Route::post('notes', [CustomerNoteController::class, 'store'])->name('notes.store');
        Route::delete('notes/{note}', [CustomerNoteController::class, 'destroy'])->whereUuid('note')->name('notes.destroy');
        Route::put('tags', [CustomerTagController::class, 'update'])->middleware('super-admin.can:customers.annotate')->name('tags.update');
    });

    Route::prefix('runs')->as('runs.')->group(function (): void {
        Route::middleware('super-admin.can:runs.view')->group(function (): void {
            Route::get('/', [RunController::class, 'index'])->name('index');
            Route::get('failures/summary', [RunFailureController::class, 'index'])->name('failures.summary');
            Route::get('{run}', [RunController::class, 'show'])->whereUuid('run')->name('show');
            Route::get('{run}/node-runs', [RunStepController::class, 'index'])->whereUuid('run')->name('node-runs');
        });

        Route::post('{run}/retry', [RunRetryController::class, 'store'])->middleware(['super-admin.can:runs.retry', 'throttle:super-admin-sensitive'])->whereUuid('run')->name('retry');
        Route::post('{run}/cancel', [RunCancelController::class, 'store'])->middleware(['super-admin.can:runs.cancel', 'throttle:super-admin-sensitive'])->whereUuid('run')->name('cancel');
    });

    Route::get('run-shares', [RunShareController::class, 'index'])->middleware('super-admin.can:runs.view')->name('run-shares.index');
    Route::delete('run-shares/{share}', [RunShareController::class, 'destroy'])->middleware(['super-admin.can:runs.cancel', 'throttle:super-admin-sensitive'])->whereUuid('share')->name('run-shares.destroy');

    Route::prefix('stats')->as('stats.')->middleware('super-admin.can:stats.view')->group(function (): void {
        Route::get('overview', [StatsController::class, 'index'])->name('overview');
        Route::get('timeseries', [StatsSeriesController::class, 'index'])->name('timeseries');
        Route::get('top-workspaces', [TopWorkspaceController::class, 'index'])->name('top-workspaces');
    });
});
