<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_list_notifications', category: 'github')]
class GitHubListNotificationsNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: List Notifications';
    }

    public function description(): string
    {
        return 'Lists the connected account’s unread notifications.';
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
                'all' => Field::boolean('Include read notifications'),
                'participating' => Field::boolean('Only where I am involved'),
                'per_page' => Field::advanced(Field::integer('Results per page', default: 30, minimum: 1, maximum: 100)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return ['notifications' => $this->get($context, '/notifications', $config, [
            'all' => ($config['all'] ?? false) ? 'true' : null,
            'participating' => ($config['participating'] ?? false) ? 'true' : null,
            'per_page' => $config['per_page'] ?? 30,
        ])];
    }
}
