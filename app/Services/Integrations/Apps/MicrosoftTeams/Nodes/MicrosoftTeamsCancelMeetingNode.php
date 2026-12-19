<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\MicrosoftTeams\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'microsoft_teams_cancel_meeting', category: 'microsoft_teams')]
class MicrosoftTeamsCancelMeetingNode extends AbstractMicrosoftTeamsNode
{
    public function name(): string
    {
        return 'Microsoft Teams: Cancel Meeting';
    }

    public function description(): string
    {
        return 'Cancels a meeting you organise and sends the attendees a cancellation with your note.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['meeting_id'],
            'properties' => [
                ...$this->credentialFields(),
                'meeting_id' => Field::text('Meeting ID', 'From Create Meeting or List Meetings.'),
                'comment' => Field::textarea('Note to attendees', 'Sent with the cancellation.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->eventId($config);
        $comment = trim(Cast::string($config['comment'] ?? ''));

        $this->call($context, $config, 'POST', self::API_URL."/me/events/{$id}/cancel", ['comment' => mb_substr($comment, 0, 5000)]);

        return ['meeting_id' => rawurldecode($id), 'cancelled' => true];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'meeting_id' => ['title' => 'Meeting ID', 'description' => 'The meeting cancelled.'],
                'cancelled' => ['title' => 'Cancelled', 'description' => 'True when it was cancelled.'],
            ],
        ];
    }
}
