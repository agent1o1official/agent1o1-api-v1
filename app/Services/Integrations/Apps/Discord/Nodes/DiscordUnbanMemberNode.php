<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_unban_member', category: 'discord')]
class DiscordUnbanMemberNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Unban Member';
    }

    public function description(): string
    {
        return 'Lifts a ban.';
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
                'user_id' => Field::text('Person', 'Their id.', '123456789012345678'),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $user = $this->id($config, 'user_id', 'The person');

        $this->discord($context, $config, 'DELETE', "/guilds/{$guild}/bans/{$user}", reason: $config['reason'] ?? null);

        return ['unbanned' => true, 'guild' => $guild, 'user_id' => $user];
    }
}
