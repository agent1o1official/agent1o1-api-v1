<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Slack\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'slack_create_channel', category: 'slack')]
class SlackCreateChannelNode extends AbstractSlackNode
{
    public function name(): string
    {
        return 'Slack: Create Channel';
    }

    public function description(): string
    {
        return 'Creates a new Slack channel, public or private.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Channel name', 'Lowercase, no spaces, up to 80 characters.', 'project-updates'),
                'is_private' => Field::boolean('Private channel'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->post($context, 'conversations.create', $config, array_filter([
            'name' => $config['name'],
            'is_private' => $config['is_private'] ?? null,
        ], fn (mixed $value): bool => $value !== null));
    }
}
