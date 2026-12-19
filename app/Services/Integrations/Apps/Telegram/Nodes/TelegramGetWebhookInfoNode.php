<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Telegram\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;
use Illuminate\Support\Facades\Date;

#[AsNode(type: 'telegram_get_webhook_info', category: 'telegram')]
class TelegramGetWebhookInfoNode extends AbstractTelegramNode
{
    public function name(): string
    {
        return 'Telegram: Get Webhook Status';
    }

    public function description(): string
    {
        return 'Shows where Telegram sends the bot\'s updates, how many are waiting, and the last delivery error. Useful when a Telegram trigger is not firing.';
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
        $info = (array) $this->call($context, $config, 'getWebhookInfo');

        return [
            'url' => ($info['url'] ?? '') !== '' ? $info['url'] : null,
            'pending_update_count' => $info['pending_update_count'] ?? 0,
            'last_error_message' => $info['last_error_message'] ?? null,
            'last_error_at' => isset($info['last_error_date']) ? Date::createFromTimestampUTC(Cast::int($info['last_error_date']))->toIso8601String() : null,
            'max_connections' => $info['max_connections'] ?? null,
            'allowed_updates' => $info['allowed_updates'] ?? [],
        ];
    }
}
