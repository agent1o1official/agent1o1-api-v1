<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_delete_role', category: 'discord')]
class DiscordDeleteRoleNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Delete Role';
    }

    public function description(): string
    {
        return 'Deletes a role from a server.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild', 'role_id'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
                'role_id' => Field::dynamic('Role', 'discord.roles', 'Pick a role, or map its id.', 'Moderator', dependsOn: ['guild']),
                'reason' => Field::advanced(Field::text('Reason', 'Shown in the server\'s audit log.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $role = $this->id($config, 'role_id', 'The role');

        $this->discord($context, $config, 'DELETE', "/guilds/{$guild}/roles/{$role}", reason: $config['reason'] ?? null);

        return ['deleted' => true, 'guild' => $guild, 'role_id' => $role];
    }
}
