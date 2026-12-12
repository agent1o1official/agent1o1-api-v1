<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_delete_channel', category: 'discord')]
class DiscordDeleteChannelNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Delete Channel';
    }

    public function description(): string
    {
        return 'Deletes a channel, category or thread, with everything in it. This can\'t be undone.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField(),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');

        $this->discord($context, $config, 'DELETE', "/channels/{$channel}", reason: $config['reason'] ?? null);

        return ['deleted' => true, 'channel_id' => $channel];
    }
}
