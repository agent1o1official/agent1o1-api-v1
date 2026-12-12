<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_guilds', category: 'discord')]
class DiscordListGuildsNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Servers';
    }

    public function description(): string
    {
        return 'Lists the servers the bot is in, with their member counts.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'limit' => Field::integer('Max results', null, 100, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guilds = array_values(array_filter((array) $this->discord($context, $config, 'GET', '/users/@me/guilds', query: ['limit' => $this->limit($config, 100, 200), 'with_counts' => 'true']), is_array(...)));

        return ['guilds' => array_map(fn (array $guild): array => [
            'id' => $guild['id'] ?? null,
            'name' => $guild['name'] ?? null,
            'owner' => $guild['owner'] ?? false,
            'member_count' => $guild['approximate_member_count'] ?? null,
            'online_count' => $guild['approximate_presence_count'] ?? null,
        ], $guilds), 'count' => count($guilds)];
    }
}
