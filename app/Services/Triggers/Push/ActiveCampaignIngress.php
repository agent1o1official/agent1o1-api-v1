<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * ActiveCampaign's webhooks, posted as a form (`type`, `date_time`, `contact[id]`
 * or `deal[id]`, …) to a URL with a token. ActiveCampaign has no event id, so a
 * delivery is told apart by its type, subject and time.
 */
class ActiveCampaignIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'activecampaign';
    }

    public function events(Request $request): array
    {
        $type = Cast::string($request->input('type'));

        if ($type === '') {
            return [];
        }

        $subject = Cast::string($request->input('contact.id') ?? $request->input('deal.id') ?? '');

        return [[
            'event_id' => hash('sha256', $this->routingKey($request).'|'.$type.'|'.$subject.'|'.Cast::string($request->input('date_time')).'|'.Cast::string($request->input('contact.email'))),
            'event_type' => $type,
            'routing_key' => $this->routingKey($request),
            'payload' => ['type' => $type, 'id' => $subject],
        ]];
    }
}
