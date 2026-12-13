<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Channels;

use App\Actions\Channels\ReceiveChannelMessages;
use App\Contracts\Channels\AcknowledgesEvents;
use App\Http\Controllers\Controller;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Take a messaging service's webhook for one account: its verification call, or messages to route. */
final class ChannelWebhookController extends Controller
{
    /** Handle the call; the URL's secret must match the account's. */
    public function __invoke(Request $request, string $account, string $secret, ChannelManager $channels, ReceiveChannelMessages $receive): Response
    {
        $found = ChannelAccount::query()->find($account);

        abort_if(! $found instanceof ChannelAccount || ! hash_equals($found->webhook_secret, $secret), 404);

        $driver = $channels->for($found->kind);
        $handshake = $driver->handshake($request, $found);

        if ($handshake instanceof Response) {
            return $handshake;
        }

        $messages = $driver->parse($request, $found);
        $receive->handle($found, $messages);

        return $driver instanceof AcknowledgesEvents ? $driver->acknowledge($request, $messages) : new JsonResponse(['ok' => true]);
    }
}
