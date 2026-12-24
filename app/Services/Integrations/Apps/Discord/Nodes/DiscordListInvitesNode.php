<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_list_invites', category: 'discord')]
class DiscordListInvitesNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: List Invites';
    }

    public function description(): string
    {
        return 'Lists the active invites of a server, with their uses.';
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
        $invites = array_values(array_filter((array) $this->discord($context, $config, 'GET', "/guilds/{$guild}/invites"), is_array(...)));

        return ['invites' => array_map(fn (array $invite): array => [
            'code' => $invite['code'] ?? null,
            'url' => isset($invite['code']) ? 'https://discord.gg/'.Cast::string($invite['code']) : null,
            'channel_id' => data_get($invite, 'channel.id'),
            'channel' => data_get($invite, 'channel.name'),
            'created_by' => data_get($invite, 'inviter.username'),
            'uses' => $invite['uses'] ?? 0,
            'max_uses' => $invite['max_uses'] ?? 0,
            'expires_at' => $invite['expires_at'] ?? null,
            'created_at' => $invite['created_at'] ?? null,
        ], $invites), 'count' => count($invites)];
    }
}
