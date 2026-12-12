<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCliq\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_cliq_send_channel_message', category: 'zoho_cliq')]
class ZohoCliqSendChannelMessageNode extends AbstractZohoCliqNode
{
    public function name(): string
    {
        return 'Zoho Cliq: Send Channel Message';
    }

    public function description(): string
    {
        return 'Posts a message to a channel, as you or as a bot.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'channel' => $this->channelField(),
                'text' => Field::textarea('Message'),
                'bot' => Field::advanced(Field::text('Send as bot', 'The unique name of a bot in the organization. Empty posts as you.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $name = $this->channelName($config);
        $bot = filled($config['bot'] ?? null) ? $this->channelName($config, 'bot') : null;

        $sent = $this->cliq($context, $config, 'POST', "/channelsbyname/{$name}/message", array_filter(['bot_unique_name' => $bot], fn (mixed $value): bool => $value !== null), ['text' => $this->requiredString($config, 'text', 'The message')]);

        return ['sent' => true, 'channel' => $name, 'id' => isset($sent['message_id']) ? Cast::string($sent['message_id']) : (isset($sent['id']) ? Cast::string($sent['id']) : null)];
    }
}
