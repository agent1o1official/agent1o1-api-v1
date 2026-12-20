<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoom_list_registrants', category: 'zoom')]
class ZoomListRegistrantsNode extends AbstractZoomNode
{
    public function name(): string
    {
        return 'Zoom: List Registrants';
    }

    public function description(): string
    {
        return 'Lists who has registered for a meeting, by whether they are approved, pending or denied.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['meeting_id'],
            'properties' => [
                ...$this->credentialFields(),
                'meeting_id' => Field::text('Meeting ID', null, '85012345678'),
                'status' => Field::select('Status', ['approved' => 'Approved', 'pending' => 'Waiting for approval', 'denied' => 'Denied'], null, 'approved'),
                'limit' => Field::integer('Most people', null, 100, 1, 300),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = in_array($config['status'] ?? 'approved', ['approved', 'pending', 'denied'], true) ? $config['status'] ?? 'approved' : 'approved';

        $body = $this->call($context, $config, 'GET', self::API_URL.'/meetings/'.$this->meetingId($config).'/registrants', query: ['status' => $status, 'page_size' => max(1, min(300, Cast::int($config['limit'] ?? 100)))]);

        $people = array_map(fn (mixed $person): array => [
            'registrant_id' => data_get($person, 'id'),
            'email' => data_get($person, 'email'),
            'first_name' => data_get($person, 'first_name'),
            'last_name' => data_get($person, 'last_name'),
            'company' => data_get($person, 'org'),
            'status' => data_get($person, 'status') ?? $status,
            'registered_at' => data_get($person, 'create_time'),
            'join_url' => data_get($person, 'join_url'),
        ], (array) ($body['registrants'] ?? []));

        return ['registrants' => $people, 'count' => count($people)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'registrants' => ['title' => 'Registrants', 'description' => 'Each: registrant_id, email, first_name, last_name, company, status, registered_at and join_url.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
