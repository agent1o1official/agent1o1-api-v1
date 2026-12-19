<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'telegram_send_contact', category: 'telegram')]
class TelegramSendContactNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Send Contact';
    }

    public function description(): string
    {
        return 'Sends a phone contact card.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['chat_id', 'phone_number', 'first_name'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->chatField(),
                'phone_number' => Field::text('Phone number', null, '+14155550123'),
                'first_name' => Field::text('First name'),
                'last_name' => Field::text('Last name'),
                ...$this->sendFields(formatting: false, buttons: false),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $chat = $this->chat($config);

        return $this->shapeMessage(Cast::array($this->call($context, $config, 'sendContact', [
            'chat_id' => $chat,
            'phone_number' => $this->requiredString($config, 'phone_number', 'The phone number'),
            'first_name' => $this->requiredString($config, 'first_name', 'The first name'),
            'last_name' => filled($config['last_name'] ?? null) ? Cast::string($config['last_name']) : null,
            ...$this->sendOptions($config, formatting: false),
        ])));
    }
}
