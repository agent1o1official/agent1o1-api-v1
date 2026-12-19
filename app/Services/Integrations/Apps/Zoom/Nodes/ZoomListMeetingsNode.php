<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoom_list_meetings', category: 'zoom')]
class ZoomListMeetingsNode extends AbstractZoomNode
{
    public function name(): string
    {
        return 'Zoom: List Meetings';
    }

    public function description(): string
    {
        return 'Lists your scheduled, upcoming or live meetings.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'which' => Field::select('Show', ['upcoming' => 'Upcoming', 'scheduled' => 'All scheduled', 'live' => 'Happening now'], null, 'upcoming'),
                'limit' => Field::integer('Most meetings', null, 30, 1, 300),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $which = in_array($config['which'] ?? 'upcoming', ['upcoming', 'scheduled', 'live'], true) ? $config['which'] ?? 'upcoming' : 'upcoming';

        $body = $this->call($context, $config, 'GET', self::API_URL.'/users/me/meetings', query: ['type' => $which, 'page_size' => max(1, min(300, Cast::int($config['limit'] ?? 30)))]);
        $meetings = array_map(fn (mixed $meeting): array => $this->shapeMeeting(Cast::array($meeting)), (array) ($body['meetings'] ?? []));

        return ['meetings' => $meetings, 'count' => count($meetings)];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'meetings' => ['title' => 'Meetings', 'description' => 'Each: meeting_id, topic, start_time, duration and join_url.'],
                'count' => ['title' => 'Count', 'description' => 'How many were returned.'],
            ],
        ];
    }
}
