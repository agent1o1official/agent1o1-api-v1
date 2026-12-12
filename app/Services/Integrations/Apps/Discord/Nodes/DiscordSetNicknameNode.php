<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'discord_set_nickname', category: 'discord')]
class DiscordSetNicknameNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Set Nickname';
    }

    public function description(): string
    {
        return 'Changes a person\'s nickname in a server, or resets it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
                'user_id' => Field::text('Person', 'Their id. Use the bot\'s own id to rename the bot.', '123456789012345678'),
                'nickname' => Field::text('Nickname', 'Up to 32 characters. Leave empty to reset it.'),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $user = $this->id($config, 'user_id', 'The person');
        $nickname = trim(Cast::string($config['nickname'] ?? ''));

        if (mb_strlen($nickname) > 32) {
            throw new InvalidArgumentException('A nickname is at most 32 characters.');
        }

        $member = (array) $this->discord($context, $config, 'PATCH', "/guilds/{$guild}/members/{$user}", ['nick' => $nickname !== '' ? $nickname : null], reason: $config['reason'] ?? null, keepNulls: true);

        return $this->shapeMember(Cast::array($member));
    }
}
