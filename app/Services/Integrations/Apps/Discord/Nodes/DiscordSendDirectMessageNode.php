<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_send_direct_message', category: 'discord')]
class DiscordSendDirectMessageNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Send Direct Message';
    }

    public function description(): string
    {
        return 'Sends a private message to a person. They must share a server with the bot and allow messages from server members.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['user_id'],
            'properties' => [
                ...$this->credentialFields(),
                'user_id' => Field::text('Person', 'The person\'s id (a number), or map it from an earlier step.', '123456789012345678'),
                ...$this->messageFields(reply: false),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $user = $this->id($config, 'user_id', 'The person');
        $body = $this->messageBody($config);
        $dm = (array) $this->discord($context, $config, 'POST', '/users/@me/channels', ['recipient_id' => $user]);
        $message = (array) $this->discord($context, $config, 'POST', '/channels/'.Cast::string($dm['id']).'/messages', Cast::array($body));

        return [...$this->shapeMessage(Cast::array($message)), 'user_id' => $user, 'dm_channel_id' => $dm['id']];
    }
}
