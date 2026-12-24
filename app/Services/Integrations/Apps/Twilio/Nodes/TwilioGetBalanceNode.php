<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_get_balance', category: 'twilio')]
class TwilioGetBalanceNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Get Balance';
    }

    public function description(): string
    {
        return 'Gets how much credit the account has left.';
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
        $balance = (array) $this->twilio($context, $config, 'GET', '/Balance.json');

        return ['balance' => isset($balance['balance']) ? Cast::float($balance['balance']) : null, 'currency' => $balance['currency'] ?? null];
    }
}
