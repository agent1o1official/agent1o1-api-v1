<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'discord_remove_reaction', category: 'discord')]
class DiscordRemoveReactionNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Remove Reaction';
    }

    public function description(): string
    {
        return 'Removes the bot\'s reaction, or another person\'s, from a message.';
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
                'user_id' => Field::advanced(Field::text('Person', 'Whose reaction to remove. Leave empty for the bot\'s own.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $channel = $this->id($config, 'channel_id', 'The channel');
        $message = $this->id($config, 'message_id', 'The message');
        $user = $this->id($config, 'user_id', 'The person', required: false) ?? '@me';

        $this->discord($context, $config, 'DELETE', "/channels/{$channel}/messages/{$message}/reactions/{$this->emoji($config)}/{$user}");

        return ['removed' => true, 'channel_id' => $channel, 'message_id' => $message, 'emoji' => trim(Cast::string($config['emoji']), ' :')];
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
