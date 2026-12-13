<?php

declare(strict_types=1);

use App\Http\Controllers\Api\Internal\V1\Channels\ChannelAccountController;
use App\Http\Controllers\Api\Internal\V1\Channels\ChannelConversationController;
use App\Http\Controllers\Api\Internal\V1\Channels\DiscordInstallController;
use App\Http\Controllers\Api\Internal\V1\Channels\SlackInstallController;
use App\Http\Controllers\Api\Internal\V1\Channels\TeamsConnectCodeController;
use Illuminate\Support\Facades\Route;

Route::prefix('workspaces/{workspace}/channels')->whereUuid('workspace')->middleware(['auth:api', 'workspace.member'])->as('channels.')->group(function (): void {
    Route::get('accounts', [ChannelAccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [ChannelAccountController::class, 'store'])->name('accounts.store');
    Route::get('accounts/{account}', [ChannelAccountController::class, 'show'])->whereUuid('account')->name('accounts.show');
    Route::patch('accounts/{account}', [ChannelAccountController::class, 'update'])->whereUuid('account')->name('accounts.update');
    Route::delete('accounts/{account}', [ChannelAccountController::class, 'destroy'])->whereUuid('account')->name('accounts.destroy');
    Route::post('slack/install', [SlackInstallController::class, 'store'])->name('slack.install');
    Route::post('discord/install', [DiscordInstallController::class, 'store'])->name('discord.install');
    Route::post('teams/connect-code', [TeamsConnectCodeController::class, 'store'])->name('teams.connect-code');
    Route::get('accounts/{account}/conversations', [ChannelConversationController::class, 'index'])->whereUuid('account')->name('conversations.index');
    Route::get('accounts/{account}/conversations/{conversation}', [ChannelConversationController::class, 'show'])->whereUuid(['account', 'conversation'])->name('conversations.show');
});
