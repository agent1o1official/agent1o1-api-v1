<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Notifications\ArchivedNotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationCatalogController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationSummaryController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ReadNotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\UnsubscribeController;
use Illuminate\Support\Facades\Route;

Route::prefix('notifications')->as('notifications.')->middleware('auth:api')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('summary', [NotificationSummaryController::class, 'show'])->name('summary');
    Route::get('catalog', [NotificationCatalogController::class, 'index'])->name('catalog');
    Route::post('read', [ReadNotificationController::class, 'store'])->name('read');
    Route::post('mark-all-read', [ReadNotificationController::class, 'store'])->name('mark-all-read');
    Route::post('archive', [ArchivedNotificationController::class, 'store'])->name('archive');
    Route::post('unarchive', [ArchivedNotificationController::class, 'destroy'])->name('unarchive');
    Route::get('preferences', [NotificationPreferenceController::class, 'show'])->name('preferences.show');
    Route::put('preferences', [NotificationPreferenceController::class, 'update'])->name('preferences.update');
    Route::post('{notification}/read', [ReadNotificationController::class, 'update'])->whereUuid('notification')->name('read-one');
    Route::delete('{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification')->name('destroy');
});

Route::post('notifications/unsubscribe/{user}', [UnsubscribeController::class, 'store'])->middleware('signed')->name('notifications.unsubscribe');

Route::prefix('workspaces/{workspace}/notification-preferences')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->group(function (): void {
    Route::get('/', [NotificationPreferenceController::class, 'show'])->name('workspaces.notification-preferences.show');
    Route::put('/', [NotificationPreferenceController::class, 'update'])->name('workspaces.notification-preferences.update');
});
