<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_add_role', category: 'discord')]
class DiscordAddRoleNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Add Role to Member';
    }

    public function description(): string
    {
        return 'Gives a person a role. The bot\'s own role must be above it.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild', 'user_id', 'role_id'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
                'user_id' => Field::text('Person', 'Their id.', '123456789012345678'),
                'role_id' => Field::dynamic('Role', 'discord.roles', 'Pick a role, or map its id.', 'Moderator', dependsOn: ['guild']),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $user = $this->id($config, 'user_id', 'The person');
        $role = $this->id($config, 'role_id', 'The role');

        $this->discord($context, $config, 'PUT', "/guilds/{$guild}/members/{$user}/roles/{$role}", reason: $config['reason'] ?? null);

        return ['added' => true, 'guild' => $guild, 'user_id' => $user, 'role_id' => $role];
    }
}
