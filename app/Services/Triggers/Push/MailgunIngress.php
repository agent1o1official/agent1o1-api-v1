<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * Mailgun's webhooks: a JSON body with a `signature` and the `event-data` (event
 * name, id, recipient, message), posted to a URL with a token. The event's own id
 * is the delivery id, so a retry is stored once.
 */
class MailgunIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'mailgun';
    }

    public function events(Request $request): array
    {
        $data = (array) $request->json('event-data', []);
        $event = Cast::string(($data['event'] ?? ''));

        if ($event === '') {
            return [];
        }

        return [[
            'event_id' => $this->routingKey($request).':'.Cast::string(($data['id'] ?? hash('sha256', $request->getContent()))),
            'event_type' => 'mailgun.'.$event,
            'routing_key' => $this->routingKey($request),
            'payload' => ['event' => $event, 'recipient' => $data['recipient'] ?? null],
        ]];
    }
}
