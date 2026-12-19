<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\MicrosoftTeams\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'microsoft_teams_get_meeting', category: 'microsoft_teams')]
class MicrosoftTeamsGetMeetingNode extends AbstractMicrosoftTeamsNode
{
    public function name(): string
    {
        return 'Microsoft Teams: Get Meeting';
    }

    public function description(): string
    {
        return 'Gets a Teams meeting’s details: when it is, its join link and who has accepted.';
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['meeting_id'],
            'properties' => [
                ...$this->credentialFields(),
                'meeting_id' => Field::text('Meeting ID', 'From Create Meeting or List Meetings.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeMeeting($this->call($context, $config, 'GET', self::API_URL.'/me/events/'.$this->eventId($config)));
    }
}
