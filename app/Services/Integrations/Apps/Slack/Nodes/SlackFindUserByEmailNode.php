<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_find_user_by_email', category: 'slack')]
class SlackFindUserByEmailNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Find User by Email';
    }

    public function description(): string
    {
        return 'Finds the Slack person with an email address.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['email'],
            'properties' => [
                ...$this->credentialFields(),
                'email' => Field::text('Email address', null, 'ada@example.com'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->get($context, 'users.lookupByEmail', $config, ['email' => trim(Cast::string($config['email']))]);
    }
}
