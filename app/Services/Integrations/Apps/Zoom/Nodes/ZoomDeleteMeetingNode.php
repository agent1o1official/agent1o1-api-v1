<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoom\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoom_delete_meeting', category: 'zoom')]
class ZoomDeleteMeetingNode extends AbstractZoomNode
{
    public function name(): string
    {
        return 'Zoom: Delete Meeting';
    }

    public function description(): string
    {
        return 'Deletes a meeting, and can tell registered attendees it was cancelled.';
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
                'meeting_id' => Field::text('Meeting ID', null, '85012345678'),
                'notify' => Field::boolean('Tell registered attendees', 'Sends them a cancellation email.', true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->meetingId($config);
        $this->call($context, $config, 'DELETE', self::API_URL."/meetings/{$id}", query: ['cancel_meeting_reminder' => (bool) ($config['notify'] ?? true) ? 'true' : 'false']);

        return ['meeting_id' => $id, 'deleted' => true];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'meeting_id' => ['title' => 'Meeting ID', 'description' => 'The meeting deleted.'],
                'deleted' => ['title' => 'Deleted', 'description' => 'True when it was deleted.'],
            ],
        ];
    }
}
