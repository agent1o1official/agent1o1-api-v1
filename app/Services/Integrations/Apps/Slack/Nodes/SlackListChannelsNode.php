<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_list_channels', category: 'slack')]
class SlackListChannelsNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: List Channels';
    }

    public function description(): string
    {
        return 'Lists channels in the Slack workspace, optionally filtered by type.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'types' => Field::select('Channel types', ['public_channel' => 'Public channels', 'private_channel' => 'Private channels', 'public_channel,private_channel' => 'Public and private', 'im' => 'Direct messages', 'mpim' => 'Group direct messages'], default: 'public_channel'),
                'limit' => Field::integer('Limit', 'Maximum channels to return.', 100, 1, 1000),
                'cursor' => Field::advanced(Field::text('Cursor', 'next_cursor from a previous page.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'conversations.list', $config, array_filter([
            'types' => $config['types'] ?? null,
            'limit' => $config['limit'] ?? null,
            'cursor' => $config['cursor'] ?? null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
