<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_delete_my_commands', category: 'telegram')]
class TelegramDeleteMyCommandsNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Delete Bot Commands';
    }

    public function description(): string
    {
        return 'Empties the bot\'s command menu.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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
        $this->call($context, $config, 'deleteMyCommands');

        return ['deleted' => true];
    }
}
