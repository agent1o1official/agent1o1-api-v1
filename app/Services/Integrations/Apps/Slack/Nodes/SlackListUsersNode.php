<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_list_users', category: 'slack')]
class SlackListUsersNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: List Users';
    }

    public function description(): string
    {
        return 'Lists users in the Slack workspace.';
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
                'limit' => Field::integer('Limit', 'Maximum users to return.', 100, 1, 1000),
                'cursor' => Field::advanced(Field::text('Cursor', 'next_cursor from a previous page.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'users.list', $config, array_filter([
            'limit' => $config['limit'] ?? null,
            'cursor' => $config['cursor'] ?? null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
