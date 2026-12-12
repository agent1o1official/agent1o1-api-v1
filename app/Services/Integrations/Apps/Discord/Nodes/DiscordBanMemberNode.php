<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'discord_ban_member', category: 'discord')]
class DiscordBanMemberNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Ban Member';
    }

    public function description(): string
    {
        return 'Bans a person from a server, optionally deleting what they posted in the last days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild', 'user_id'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
                'user_id' => Field::text('Person', 'Their id. They don\'t have to be in the server.', '123456789012345678'),
                'delete_days' => Field::integer('Delete their messages of the last (days)', '0 to 7.', 0, 0, 7),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $user = $this->id($config, 'user_id', 'The person');
        $days = Cast::int($config['delete_days'] ?? 0);

        if ($days < 0 || $days > 7) {
            throw new InvalidArgumentException('Messages can be deleted for the last 0 to 7 days.');
        }

        $this->discord($context, $config, 'PUT', "/guilds/{$guild}/bans/{$user}", ['delete_message_seconds' => $days * 86400], reason: $config['reason'] ?? null);

        return ['banned' => true, 'guild' => $guild, 'user_id' => $user];
    }
}
