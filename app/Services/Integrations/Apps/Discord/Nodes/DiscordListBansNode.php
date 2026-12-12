<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_bans', category: 'discord')]
class DiscordListBansNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Bans';
    }

    public function description(): string
    {
        return 'Lists the people banned from a server, with the reason.';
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
                'limit' => Field::integer('Max results', null, 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $bans = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/guilds/{$guild}/bans", query: ['limit' => $this->limit($config, 100, 1000)]), is_array(...)));

        return ['bans' => array_map(fn (array $ban): array => [...$this->shapeUser(Cast::array($ban['user'] ?? [])), 'reason' => $ban['reason'] ?? null], $bans), 'count' => count($bans)];
    }
}
