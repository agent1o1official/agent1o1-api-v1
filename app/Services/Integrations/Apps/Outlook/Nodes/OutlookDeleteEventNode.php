<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_delete_event', category: 'outlook')]
class OutlookDeleteEventNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Delete Event';
    }

    public function description(): string
    {
        return 'Deletes a calendar event.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['event_id'],
            'properties' => [
                ...$this->credentialFields(),
                'event_id' => Field::dynamic('Event', 'outlook.events', 'Pick an upcoming event, or map an event ID.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->delete($context, '/me/events/'.rawurlencode(Cast::string($config['event_id'])), $config);
    }
}
