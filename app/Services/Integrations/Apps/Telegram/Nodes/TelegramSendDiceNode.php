<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_dice', category: 'telegram')]
class TelegramSendDiceNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Dice';
    }

    public function description(): string
    {
        return 'Sends an animated die, dart, ball, bowling pin or slot machine with a random result.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'emoji' => Field::select('Kind', ['🎲' => 'Dice', '🎯' => 'Dart', '🏀' => 'Basketball', '⚽' => 'Football', '🎳' => 'Bowling', '🎰' => 'Slot machine'], null, '🎲'),
                ...$this->sendFields(formatting: false, buttons: false),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);
        $message = (array) $this->call($context, $config, 'sendDice', ['chat_id' => $chat, 'emoji' => Cast::string($config['emoji'] ?? '🎲'), ...$this->sendOptions($config, formatting: false)]);

        return [...$this->shapeMessage(Cast::array($message)), 'emoji' => data_get($message, 'dice.emoji'), 'value' => data_get($message, 'dice.value')];
    }
}
