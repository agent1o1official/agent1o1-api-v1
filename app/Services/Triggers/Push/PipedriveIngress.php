<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * Pipedrive's webhooks: a JSON body with `meta` (the object, the action, the time
 * and the record's id) and the record, posted to a URL with a token. The record id
 * alone repeats for every change to it, so the event's time is part of the delivery
 * id; Pipedrive retries a failed delivery with the same time, so a retry is stored once.
 */
class PipedriveIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'pipedrive';
    }

    public function events(Request $request): array
    {
        $meta = (array) $request->json('meta', []);
        $object = Cast::string(($meta['object'] ?? ''));

        if ($object === '') {
            return [];
        }

        return [[
            'event_id' => hash('sha256', $this->routingKey($request).'|'.$object.'|'.Cast::string($meta['action'] ?? '').'|'.Cast::string($meta['id'] ?? '').'|'.Cast::string($meta['timestamp_micro'] ?? $meta['timestamp'] ?? hash('sha256', $request->getContent()))),
            'event_type' => 'pipedrive.'.$object.'.'.Cast::string($meta['action'] ?? 'event'),
            'routing_key' => $this->routingKey($request),
            'payload' => ['object' => $object, 'action' => $meta['action'] ?? null, 'record_id' => $meta['id'] ?? null],
        ]];
    }
}
