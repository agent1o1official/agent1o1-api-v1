<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Twilio\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'twilio_get_account', category: 'twilio')]
class TwilioGetAccountNode extends AbstractTwilioNode
{
    public function name(): string
    {
        return 'Twilio: Get Account';
    }

    public function description(): string
    {
        return 'Gets the account\'s name, status and type (trial or full).';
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
        $account = (array) $this->twilio($context, $config, 'GET', '.json');

        return ['sid' => $account['sid'] ?? null, 'friendly_name' => $account['friendly_name'] ?? null, 'status' => $account['status'] ?? null, 'type' => $account['type'] ?? null, 'date_created' => $this->date($account['date_created'] ?? null)];
    }
}
