<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks\Triggers;

use App\Contracts\Triggers\ProviderIngress;
use App\Contracts\Triggers\RepliesToDelivery;
use App\Http\Controllers\Controller;
use App\Jobs\Triggers\RouteProviderEventJob;
use App\Models\Triggers\ProviderEvent;
use App\Services\Triggers\Push\PushSources;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Take the events a provider pushes for every connected account at once.
 *
 * It verifies the request, answers a handshake, stores each event once and
 * queues its routing, then answers at once, since providers give a few
 * seconds and retry when we are slow.
 */
final class ProviderIngressController extends Controller
{
    /** Take the delivery. */
    public function __invoke(Request $request, string $provider, PushSources $sources): Response
    {
        $ingress = $sources->ingress($provider);

        abort_if(! $ingress instanceof ProviderIngress, 404);
        abort_unless($ingress->verify($request), 401, 'Invalid signature.');

        $handshake = $ingress->handshake($request);

        if ($handshake instanceof Response) {
            return $handshake;
        }

        if (is_array($handshake)) {
            return response()->json($handshake);
        }

        foreach ($ingress->events($request) as $incoming) {
            try {
                $event = ProviderEvent::query()->firstOrCreate(['provider' => $provider, 'event_id' => $incoming['event_id']], [
                    'event_type' => $incoming['event_type'],
                    'routing_key' => $incoming['routing_key'],
                    'payload' => $incoming['payload'],
                    'received_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            if ($event->wasRecentlyCreated) {
                dispatch(new RouteProviderEventJob($event));
            }
        }

        if ($ingress instanceof RepliesToDelivery) {
            $reply = $ingress->reply($request);

            return $reply instanceof Response ? $reply : response()->json($reply);
        }

        return response()->json(['ok' => true]);
    }
}
