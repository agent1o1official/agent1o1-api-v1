<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_roles', category: 'discord')]
class DiscordListRolesNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Roles';
    }

    public function description(): string
    {
        return 'Lists the roles of a server, highest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['guild'],
            'properties' => [
                ...$this->credentialFields(),
                'guild' => $this->guildField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $roles = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/guilds/{$guild}/roles"), is_array(...)));
        usort($roles, fn (array $a, array $b): int => ($b['position'] ?? 0) <=> ($a['position'] ?? 0));

        return ['roles' => array_map(fn (array $role): array => $this->shapeRole(Cast::array($role)), $roles), 'count' => count($roles)];
    }
}
