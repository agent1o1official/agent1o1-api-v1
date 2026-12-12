<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inbound webhooks: /api/hooks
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
