<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\Billing\PaymentWebhookController;
use App\Http\Controllers\Webhooks\Channels\ChannelPlatformWebhookController;
use App\Http\Controllers\Webhooks\Channels\ChannelWebhookController;
use App\Http\Controllers\Webhooks\Channels\DiscordOAuthController;
use App\Http\Controllers\Webhooks\Channels\SlackOAuthController;
use App\Http\Controllers\Webhooks\Triggers\ProviderIngressController;
use App\Http\Controllers\Webhooks\Triggers\TriggerWebhookController;
use App\Http\Controllers\Webhooks\Workflows\WaitCallbackController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inbound Webhooks
|--------------------------------------------------------------------------
|
| Calls from outside services (WhatsApp, Telegram, Slack and others) at
| /api/hooks. No session or token: each route checks its own provider
| signature or URL token. Controllers live in
| App\Http\Controllers\Webhooks\<Provider>.
|
*/

Route::prefix('hooks')->as('hooks.')->group(function (): void {
    Route::match(['get', 'post'], 'apps/{provider}', ProviderIngressController::class)->where('provider', '[a-z_]+')->middleware('throttle:1200,1,hooks-apps')->name('apps');
    Route::post('channels/{kind}/events', ChannelPlatformWebhookController::class)->whereIn('kind', ['slack', 'email', 'teams', 'discord', 'sms'])->middleware('throttle:1200,1,hooks-channels')->name('channels.platform');
    Route::get('channels/slack/oauth', SlackOAuthController::class)->middleware('throttle:60,1,hooks-slack-oauth')->name('channels.slack-oauth');
    Route::get('channels/discord/oauth', DiscordOAuthController::class)->middleware('throttle:60,1,hooks-discord-oauth')->name('channels.discord-oauth');
    Route::match(['get', 'post'], 'channels/{account}/{secret}', ChannelWebhookController::class)->whereUuid('account')->where('secret', '[A-Za-z0-9]{64}')->middleware('throttle:channel-hooks')->name('channels');
    Route::post('wait/{token}', WaitCallbackController::class)->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:trigger-hooks')->name('wait-callback');
    Route::match(['get', 'post'], '{token}', TriggerWebhookController::class)->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:trigger-hooks')->name('trigger');
});

/*
|--------------------------------------------------------------------------
| Billing Webhooks
|--------------------------------------------------------------------------
|
| Stripe's and Razorpay's billing webhooks, at /api/{stripe|razorpay}/webhook,
| each verified by the gateway's own signature.
|
*/

Route::post('{gateway}/webhook', PaymentWebhookController::class)->whereIn('gateway', ['stripe', 'razorpay'])->name('billing.webhooks');
