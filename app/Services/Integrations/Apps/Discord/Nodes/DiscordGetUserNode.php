<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Discord\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'discord_get_user', category: 'discord')]
class DiscordGetUserNode extends AbstractDiscordNode
{
    public function name(): string
    {
        return 'Discord: Get User';
    }

    public function description(): string
    {
        return 'Gets a Discord account\'s username, display name and avatar from its id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['user_id'],
            'properties' => [
                ...$this->credentialFields(),
                'user_id' => Field::text('Person', 'Their id.', '123456789012345678'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeUser(Cast::array($this->discord($context, $config, 'GET', '/users/'.$this->id($config, 'user_id', 'The person'))));
    }
}
