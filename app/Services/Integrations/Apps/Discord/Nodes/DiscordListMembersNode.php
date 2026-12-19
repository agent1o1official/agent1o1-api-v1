<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_members', category: 'discord')]
class DiscordListMembersNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Members';
    }

    public function description(): string
    {
        return 'Lists the members of a server (needs the bot\'s "Server Members" intent switched on in the Developer Portal).';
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
                'after' => Field::advanced(Field::text('After person', 'Continue after this person\'s id, to read the next page.')),
                'limit' => Field::integer('Max results', null, 100, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $guild = $this->id($config, 'guild', 'The server');
        $members = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/guilds/{$guild}/members", query: ['limit' => $this->limit($config, 100, 1000), 'after' => $this->id($config, 'after', 'The person', required: false)]), is_array(...)));

        return ['members' => array_map(fn (array $member): array => $this->shapeMember(Cast::array($member)), $members), 'count' => count($members), 'last_id' => data_get(end($members) ?: [], 'user.id')];
    }
}
