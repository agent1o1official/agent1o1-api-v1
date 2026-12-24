<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_get_my_commands', category: 'telegram')]
class TelegramGetMyCommandsNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get Bot Commands';
    }

    public function description(): string
    {
        return 'Lists the commands in the bot\'s menu.';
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
        $commands = array_values(array_filter((array) $this->call($context, $config, 'getMyCommands'), is_array(...)));

        return ['commands' => $commands, 'count' => count($commands)];
    }
}
