<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\Billing\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inbound webhooks: /api/hooks, and billing at /api/{stripe|razorpay}/webhook
|--------------------------------------------------------------------------
|
| Calls from outside services (WhatsApp, Telegram, Slack, Stripe, Razorpay...).
| No session or token: each route checks its own provider signature or URL token.
| Controllers live in App\Http\Controllers\Webhooks\<Provider>.
|
*/

Route::prefix('hooks')->as('hooks.')->group(function (): void {
    //
});

Route::post('{gateway}/webhook', PaymentWebhookController::class)->whereIn('gateway', ['stripe', 'razorpay'])->name('billing.webhooks');
