<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_send_message', category: 'discord')]
class DiscordSendMessageNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Send Message';
    }

    public function description(): string
    {
        return 'Posts a message to a channel as the bot, with optional embed, buttons and a reply.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField('Channel', 'The channel to post in. Pick one, or map its id.'),
                ...$this->messageFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');

        return $this->shapeMessage(Cast::array($this->discord($context, $config, 'POST', "/channels/{$channel}/messages", Cast::array($this->messageBody($config)))));
    }
}
