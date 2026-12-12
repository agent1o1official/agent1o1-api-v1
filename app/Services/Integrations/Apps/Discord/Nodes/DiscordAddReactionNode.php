<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'discord_add_reaction', category: 'discord')]
class DiscordAddReactionNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Add Reaction';
    }

    public function description(): string
    {
        return 'Reacts to a message with an emoji as the bot.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['channel_id', 'message_id', 'emoji'],
            'properties' => [
                ...$this->credentialFields(),
                'channel_id' => $this->channelField(),
                'message_id' => Field::text('Message id', null, '123456789012345678'),
                'emoji' => Field::text('Emoji', 'The emoji itself (👍), or a server emoji as name:id.', '👍'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');
        $message = $this->id($config, 'message_id', 'The message');

        $this->discord($context, $config, 'PUT', "/channels/{$channel}/messages/{$message}/reactions/{$this->emoji($config)}/@me");

        return ['reacted' => true, 'channel_id' => $channel, 'message_id' => $message, 'emoji' => trim(Cast::string($config['emoji']), ' :')];
    }

    /**
     * The emoji as the URL path wants it.
     *
     * @param  array<string, mixed>  $config
     *
     * @throws InvalidArgumentException
     */
    protected function emoji(array $config): string
    {
        $emoji = trim(Cast::string($config['emoji'] ?? ''), " :\t\n");

        return $emoji !== '' ? rawurlencode($emoji) : throw new InvalidArgumentException('The emoji is required.');
    }
}
