<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_get_me', category: 'discord')]
class DiscordGetMeNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Get Bot';
    }

    public function description(): string
    {
        return 'Gets the bot\'s own id and name, and how many servers it is in.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $bot = (array) $this->discord($context, $config, 'GET', '/users/@me');
        $guilds = (array) $this->discord($context, $config, 'GET', '/users/@me/guilds', query: ['limit' => 200]);

        return [...$this->shapeUser(Cast::array($bot)), 'server_count' => count($guilds)];
    }
}
