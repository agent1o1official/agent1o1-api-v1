<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_edit_message', category: 'discord')]
class DiscordEditMessageNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Edit Message';
    }

    public function description(): string
    {
        return 'Changes the text, embed or buttons of a message the bot posted.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id', 'message_id'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField(),
                'message_id' => Field::text('Message id', 'From the Send Message step or a trigger.', '123456789012345678'),
                ...$this->messageFields(reply: false),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');
        $message = $this->id($config, 'message_id', 'The message');
        $body = $this->messageBody($config, allowEmpty: true);
        unset($body['message_reference'], $body['tts']);

        return $this->shapeMessage(Cast::array($this->discord($context, $config, 'PATCH', "/channels/{$channel}/messages/{$message}", Cast::array($body))));
    }
}
