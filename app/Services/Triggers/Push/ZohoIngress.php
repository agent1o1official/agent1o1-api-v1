<?php

declare(strict_types=1);

namespace App\Services\Triggers\Push;

use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;

/**
 * Zoho CRM's notifications: a JSON body naming the module, the operation (`insert`,
 * `update`, `delete`), the ids of the records and the channel, posted to a URL with
 * a token. Zoho sends the time of the notification, so two changes to one record are
 * two events and a retry is stored once.
 */
class ZohoIngress extends AbstractTokenIngress
{
    public function provider(): string
    {
        return 'zoho';
    }

    public function events(Request $request): array
    {
        $module = Cast::string($request->json('module'));

        if ($module === '') {
            return [];
        }

        return [[
            'event_id' => hash('sha256', $this->routingKey($request).'|'.Cast::string($request->json('channel_id')).'|'.Cast::string($request->json('operation')).'|'.json_encode(Cast::string($request->json('ids'))).'|'.Cast::string($request->json('server_time'))),
            'event_type' => 'zoho.'.strtolower($module).'.'.Cast::string($request->json('operation') ?? 'event'),
            'routing_key' => $this->routingKey($request),
            'payload' => ['module' => $module, 'operation' => $request->json('operation'), 'ids' => (array) $request->json('ids', [])],
        ]];
    }
}
