<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Notifications\AnnouncementController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ArchivedNotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ChangelogController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ChangelogFeedController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ChangelogLatestMajorController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ChangelogReadController;
use App\Http\Controllers\Api\Internal\V1\Notifications\CommunicationPreferenceController;
use App\Http\Controllers\Api\Internal\V1\Notifications\DeletedNotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationCatalogController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationChannelController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationChannelSecretController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationChannelTestController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationDeliveryController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationPreferenceController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationRouteController;
use App\Http\Controllers\Api\Internal\V1\Notifications\NotificationSummaryController;
use App\Http\Controllers\Api\Internal\V1\Notifications\ReadNotificationController;
use App\Http\Controllers\Api\Internal\V1\Notifications\UnsubscribeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Notifications
|--------------------------------------------------------------------------
|
| The signed-in member's notification inbox, summary and preferences.
|
*/

Route::prefix('notifications')->as('notifications.')->middleware('auth:api')->group(function (): void {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('summary', [NotificationSummaryController::class, 'show'])->name('summary');
    Route::get('catalog', [NotificationCatalogController::class, 'index'])->name('catalog');
    Route::post('read', [ReadNotificationController::class, 'store'])->name('read');
    Route::post('mark-all-read', [ReadNotificationController::class, 'store'])->name('mark-all-read');
    Route::post('archive', [ArchivedNotificationController::class, 'store'])->name('archive');
    Route::post('unarchive', [ArchivedNotificationController::class, 'destroy'])->name('unarchive');
    Route::post('delete', [DeletedNotificationController::class, 'store'])->name('delete');
    Route::get('preferences', [NotificationPreferenceController::class, 'show'])->name('preferences.show');
    Route::put('preferences', [NotificationPreferenceController::class, 'update'])->name('preferences.update');
    Route::post('{notification}/read', [ReadNotificationController::class, 'update'])->whereUuid('notification')->name('read-one');
    Route::delete('{notification}', [NotificationController::class, 'destroy'])->whereUuid('notification')->name('destroy');
});

/*
|--------------------------------------------------------------------------
| Announcements and Changelog Reads
|--------------------------------------------------------------------------
|
| In-app announcements, and which changelog entries the member has read.
|
*/

Route::middleware('auth:api')->group(function (): void {
    Route::get('announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::delete('announcements/{announcement}', [AnnouncementController::class, 'destroy'])->whereUuid('announcement')->name('announcements.dismiss');
    Route::get('communication-preferences', [CommunicationPreferenceController::class, 'show'])->name('communication-preferences.show');
    Route::patch('communication-preferences', [CommunicationPreferenceController::class, 'update'])->name('communication-preferences.update');
    Route::get('changelog-reads', [ChangelogReadController::class, 'index'])->name('changelog.unread');
    Route::post('changelog-reads', [ChangelogReadController::class, 'store'])->name('changelog.read');
    Route::put('changelog-reads/{entry}', [ChangelogReadController::class, 'update'])->whereUuid('entry')->name('changelog.read-one');
});

/*
|--------------------------------------------------------------------------
| Changelog
|--------------------------------------------------------------------------
|
| The public changelog and its feeds, readable without a sign-in. A sign-in
| that has expired is refused, so the app refreshes it and asks again.
|
*/

Route::get('changelog', [ChangelogController::class, 'index'])->middleware(['throttle:changelog-reads', 'auth.optional'])->name('changelog.index');
Route::get('changelog/latest-major', [ChangelogLatestMajorController::class, 'show'])->middleware(['throttle:changelog-reads', 'auth.optional'])->name('changelog.latest-major');
Route::get('changelog/feed.{format}', [ChangelogFeedController::class, 'show'])->whereIn('format', ['rss', 'json'])->middleware('throttle:60,1')->name('changelog.feed');
Route::get('changelog/{slug}', [ChangelogController::class, 'show'])->where('slug', '[A-Za-z0-9_-]+')->middleware(['throttle:changelog-reads', 'auth.optional'])->name('changelog.show');

/*
|--------------------------------------------------------------------------
| Unsubscribe
|--------------------------------------------------------------------------
|
| Unsubscribing from an email link, including RFC 8058 one-click
| unsubscribe. There is no session, so the URL signature is the
| authentication.
|
*/

Route::get('notifications/unsubscribe/{user}', [UnsubscribeController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('notifications.unsubscribe.show');
Route::post('notifications/unsubscribe/{user}', [UnsubscribeController::class, 'store'])->middleware(['signed', 'throttle:30,1'])->name('notifications.unsubscribe');

/*
|--------------------------------------------------------------------------
| Workspace Notifications
|--------------------------------------------------------------------------
|
| Where a workspace's notifications go: its preferences, chat and webhook
| channels, and routing rules.
|
*/

Route::prefix('workspaces/{workspace}')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->scopeBindings()->as('workspaces.')->group(function (): void {
    Route::get('notification-preferences', [NotificationPreferenceController::class, 'show'])->name('notification-preferences.show');
    Route::put('notification-preferences', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');

    Route::get('notification-channels', [NotificationChannelController::class, 'index'])->name('notification-channels.index');
    Route::post('notification-channels', [NotificationChannelController::class, 'store'])->name('notification-channels.store');
    Route::patch('notification-channels/{notificationChannel}', [NotificationChannelController::class, 'update'])->whereUuid('notificationChannel')->name('notification-channels.update');
    Route::delete('notification-channels/{notificationChannel}', [NotificationChannelController::class, 'destroy'])->whereUuid('notificationChannel')->name('notification-channels.destroy');
    Route::post('notification-channels/{notificationChannel}/test', [NotificationChannelTestController::class, 'store'])->whereUuid('notificationChannel')->name('notification-channels.test');
    Route::post('notification-channels/{notificationChannel}/rotate-secret', [NotificationChannelSecretController::class, 'update'])->whereUuid('notificationChannel')->name('notification-channels.rotate-secret');
    Route::get('notification-channels/{notificationChannel}/deliveries', [NotificationDeliveryController::class, 'index'])->whereUuid('notificationChannel')->name('notification-channels.deliveries');

    Route::get('notification-routes', [NotificationRouteController::class, 'index'])->name('notification-routes.index');
    Route::post('notification-routes', [NotificationRouteController::class, 'store'])->name('notification-routes.store');
    Route::patch('notification-routes/{notificationRoute}', [NotificationRouteController::class, 'update'])->whereUuid('notificationRoute')->name('notification-routes.update');
    Route::delete('notification-routes/{notificationRoute}', [NotificationRouteController::class, 'destroy'])->whereUuid('notificationRoute')->name('notification-routes.destroy');
});
