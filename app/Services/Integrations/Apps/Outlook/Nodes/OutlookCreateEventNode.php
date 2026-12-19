<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Outlook\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'outlook_create_event', category: 'outlook')]
class OutlookCreateEventNode extends AbstractOutlookNode
{
    public function name(): string
    {
        return 'Outlook: Create Event';
    }

    public function description(): string
    {
        return 'Creates a calendar event and invites any attendees.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['subject', 'start_at', 'end_at'],
            'properties' => [
                ...$this->credentialFields(),
                'subject' => Field::text('Title', null, 'Team sync'),
                'body' => Field::textarea('Description'),
                'start_at' => Field::datetime('Starts at'),
                'end_at' => Field::datetime('Ends at'),
                'attendees' => Field::emails('Attendees'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, '/me/events', $config, [
            'subject' => $config['subject'],
            'body' => ['contentType' => 'Text', 'content' => $config['body'] ?? ''],
            'start' => ['dateTime' => now()->parse(Cast::string($config['start_at']))->utc()->format('Y-m-d\\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => now()->parse(Cast::string($config['end_at']))->utc()->format('Y-m-d\\TH:i:s'), 'timeZone' => 'UTC'],
            'attendees' => array_map(fn (array $recipient): array => [...$recipient, 'type' => 'required'], $this->recipients($config['attendees'] ?? null)),
        ]);
    }
}
