<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Channels;

use App\Actions\Channels\ReceiveChannelMessages;
use App\Contracts\Channels\AcknowledgesEvents;
use App\Contracts\Channels\RoutesByPayload;
use App\Enums\Channels\ChannelKind;
use App\Http\Controllers\Controller;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Take a platform app's shared webhook: its verification call, or an event for whichever installed account it names. */
final class ChannelPlatformWebhookController extends Controller
{
    /** Handle the call; an event for an account nobody installed is acknowledged and dropped. */
    public function __invoke(Request $request, string $kind, ChannelManager $channels, ReceiveChannelMessages $receive): Response
    {
        $driver = $channels->for(ChannelKind::from($kind));

        abort_unless($driver instanceof RoutesByPayload, 404);

        $handshake = $driver->platformHandshake($request);

        if ($handshake instanceof Response) {
            return $handshake;
        }

        $account = $driver->accountFor($request);
        $messages = [];

        if ($account instanceof ChannelAccount) {
            $messages = $driver->parse($request, $account);
            $receive->handle($account, $messages);
        }

        return $driver instanceof AcknowledgesEvents ? $driver->acknowledge($request, $messages) : new JsonResponse(['ok' => true]);
    }
}
