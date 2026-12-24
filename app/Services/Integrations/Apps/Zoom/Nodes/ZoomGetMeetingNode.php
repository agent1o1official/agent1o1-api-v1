<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoom_get_meeting', category: 'zoom')]
class ZoomGetMeetingNode extends AbstractZoomNode
{
    public function name(): string
    {
        return 'Zoom: Get Meeting';
    }

    public function description(): string
    {
        return 'Gets a meeting’s details: topic, time, length and its join link.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['meeting_id'],
            'properties' => [
                ...$this->credentialFields(),
                'meeting_id' => Field::text('Meeting ID', 'From Create Meeting or List Meetings.', '85012345678'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeMeeting($this->call($context, $config, 'GET', self::API_URL.'/meetings/'.$this->meetingId($config)));
    }
}
