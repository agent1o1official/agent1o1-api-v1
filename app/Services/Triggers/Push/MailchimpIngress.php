<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * Mailchimp's audience webhooks, sent as a form (`type`, `fired_at`, `data[...]`)
 * to a URL with a token. Mailchimp also calls the URL without an event to check
 * it, which carries nothing to store.
 */
class MailchimpIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'mailchimp';
    }

    public function events(Request $request): array
    {
        $type = Cast::string($request->input('type'));

        if ($type === '') {
            return [];
        }

        $data = (array) $request->input('data', []);

        return [[
            'event_id' => hash('sha256', $type.'|'.Cast::string($request->input('fired_at')).'|'.Cast::string($data['email'] ?? $data['id'] ?? '').'|'.Cast::string($data['list_id'] ?? '').'|'.$this->routingKey($request)),
            'event_type' => $type,
            'routing_key' => $this->routingKey($request),
            'payload' => ['type' => $type, 'list_id' => $data['list_id'] ?? null],
        ]];
    }
}
