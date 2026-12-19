<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_get_user', category: 'slack')]
class SlackGetUserNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Get User';
    }

    public function description(): string
    {
        return 'Reads a person: their name, title, time zone and email.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['user'],
            'properties' => [
                ...$this->credentialFields(),
                'user' => Field::dynamic('Person', 'slack.users', 'Pick a person, or enter a Slack user ID.', 'U0123456789'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'users.info', $config, ['user' => $config['user']]);
    }
}
