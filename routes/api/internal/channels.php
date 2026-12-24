<?php

declare(strict_types=1);

use App\Enums\Channels\ChannelKind;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelAccountController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelAvailabilityController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelConversationController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelCredentialsController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelIdentityController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelInstallCompletionController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelInterestController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelLinkCodeController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelPlaceController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelSetupController;
use App\Http\Controllers\Api\Internal\V1\Channels\DeviceController;
use App\Http\Controllers\Api\Internal\V1\Channels\DiscordInstallController;
use App\Http\Controllers\Api\Internal\V1\Channels\PhoneLinkController;
use App\Http\Controllers\Api\Internal\V1\Channels\SlackInstallController;
use App\Http\Controllers\Api\Internal\V1\Channels\SlackManifestController;
use App\Http\Controllers\Api\Internal\V1\Channels\TeamsConnectCodeController;
use App\Http\Controllers\Api\Internal\V1\Channels\TeamsPackageController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Channels
|--------------------------------------------------------------------------
|
| The places a workspace's agents and Orb answer outside the app:
| connected accounts, linking people's identities, installing the Slack,
| Discord and Teams apps, and the conversations held there.
|
*/

Route::prefix('workspaces/{workspace}/channels')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('channels.')->group(function (): void {
    Route::get('availability', [ChannelAvailabilityController::class, 'index'])->name('availability');
    Route::post('availability/{kind}/interest', [ChannelInterestController::class, 'store'])->whereIn('kind', ChannelKind::cases())->middleware('throttle:20,1')->name('availability.interest');
    Route::delete('availability/{kind}/interest', [ChannelInterestController::class, 'destroy'])->whereIn('kind', ChannelKind::cases())->middleware('throttle:20,1')->name('availability.interest.destroy');
    Route::get('accounts', [ChannelAccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [ChannelAccountController::class, 'store'])->middleware('throttle:10,1')->name('accounts.store');
    Route::get('accounts/{account}', [ChannelAccountController::class, 'show'])->whereUuid('account')->name('accounts.show');
    Route::patch('accounts/{account}', [ChannelAccountController::class, 'update'])->whereUuid('account')->name('accounts.update');
    Route::delete('accounts/{account}', [ChannelAccountController::class, 'destroy'])->whereUuid('account')->name('accounts.destroy');
    Route::get('accounts/{account}/setup', [ChannelSetupController::class, 'show'])->whereUuid('account')->name('accounts.setup');
    Route::put('accounts/{account}/credentials', [ChannelCredentialsController::class, 'update'])->whereUuid('account')->middleware('throttle:10,1')->name('accounts.credentials');
    Route::post('link-code', [ChannelLinkCodeController::class, 'store'])->middleware('throttle:10,1')->name('link-code');
    Route::post('phone-link', [PhoneLinkController::class, 'store'])->middleware('throttle:6,1')->name('phone-link.start');
    Route::post('phone-link/confirm', [PhoneLinkController::class, 'update'])->middleware('throttle:10,1')->name('phone-link.confirm');
    Route::get('identities', [ChannelIdentityController::class, 'index'])->name('identities.index');
    Route::delete('identities/{identity}', [ChannelIdentityController::class, 'destroy'])->whereUuid('identity')->name('identities.destroy');
    Route::post('slack/install', [SlackInstallController::class, 'store'])->name('slack.install');
    Route::get('slack/manifest', [SlackManifestController::class, 'show'])->name('slack.manifest');
    Route::post('discord/install', [DiscordInstallController::class, 'store'])->name('discord.install');
    Route::get('teams/package', [TeamsPackageController::class, 'show'])->name('teams.package');
    Route::post('teams/connect-code', [TeamsConnectCodeController::class, 'store'])->middleware('throttle:10,1')->name('teams.connect-code');
    Route::get('accounts/{account}/places', [ChannelPlaceController::class, 'index'])->whereUuid('account')->middleware('throttle:30,1')->name('accounts.places');
    Route::get('accounts/{account}/conversations', [ChannelConversationController::class, 'index'])->whereUuid('account')->name('conversations.index');
    Route::get('accounts/{account}/conversations/{conversation}', [ChannelConversationController::class, 'show'])->whereUuid(['account', 'conversation'])->name('conversations.show');
});

/*
|--------------------------------------------------------------------------
| Finishing an Install
|--------------------------------------------------------------------------
|
| Finishing a Slack or Discord install, signed in as the member who
| started it. Not workspace-scoped: the `state` says which workspace it
| belongs to.
|
*/

Route::post('channels/install/complete', [ChannelInstallCompletionController::class, 'store'])->middleware(['auth:api', 'throttle:60,1'])->name('channels.install.complete');

/*
|--------------------------------------------------------------------------
| Devices
|--------------------------------------------------------------------------
|
| The signed-in member's own devices and their push tokens, removed when
| they sign out on one.
|
*/

Route::prefix('devices')->middleware('auth:api')->as('devices.')->group(function (): void {
    Route::get('/', [DeviceController::class, 'index'])->name('index');
    Route::post('/', [DeviceController::class, 'store'])->name('store');
    Route::patch('{device}', [DeviceController::class, 'update'])->whereUuid('device')->name('update');
    Route::delete('{device}', [DeviceController::class, 'destroy'])->whereUuid('device')->name('destroy');
});
