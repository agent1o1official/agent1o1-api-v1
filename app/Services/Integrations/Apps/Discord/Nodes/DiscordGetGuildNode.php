<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_get_guild', category: 'discord')]
class DiscordGetGuildNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Get Server';
    }

    public function description(): string
    {
        return 'Gets a server\'s name, owner, member counts and settings.';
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
        $info = (array) $this->discord($context, $config, 'GET', "/guilds/{$guild}", query: ['with_counts' => 'true']);

        return [
            'id' => $info['id'] ?? null,
            'name' => $info['name'] ?? null,
            'description' => $info['description'] ?? null,
            'owner_id' => $info['owner_id'] ?? null,
            'member_count' => $info['approximate_member_count'] ?? null,
            'online_count' => $info['approximate_presence_count'] ?? null,
            'boost_level' => $info['premium_tier'] ?? 0,
            'boost_count' => $info['premium_subscription_count'] ?? 0,
            'preferred_locale' => $info['preferred_locale'] ?? null,
            'vanity_url' => $info['vanity_url_code'] ?? null,
            'created_at' => $this->snowflakeTime($info['id'] ?? null),
        ];
    }
}
