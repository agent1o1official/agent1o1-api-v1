<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * Kit's webhooks: a JSON body naming the subscriber (or purchase), posted to a
 * URL with a token. Kit sends no event name or id of its own, so a delivery is
 * told apart by what it holds: the subscriber or purchase id and, for a tag or
 * form event, the tag or form, plus the time it was received to the second.
 */
class KitIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'kit';
    }

    public function events(Request $request): array
    {
        $body = $request->json()->all();

        if ($body === []) {
            return [];
        }

        $subject = Cast::string(data_get($body, 'subscriber.id') ?? data_get($body, 'id') ?? data_get($body, 'purchase.id') ?? hash('sha256', $request->getContent()));

        return [[
            'event_id' => hash('sha256', $this->routingKey($request).'|'.$subject.'|'.Cast::string(data_get($body, 'tag.id') ?? data_get($body, 'form.id') ?? '').'|'.Cast::string(data_get($body, 'subscriber.updated_at') ?? data_get($body, 'created_at') ?? now()->format('Y-m-d H:i:s'))),
            'event_type' => 'kit.event',
            'routing_key' => $this->routingKey($request),
            'payload' => ['subscriber_id' => data_get($body, 'subscriber.id')],
        ]];
    }
}
