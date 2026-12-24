<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_get_account', category: 'hubspot')]
class HubSpotGetAccountNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: Get Account';
    }

    public function description(): string
    {
        return 'Reads the connected HubSpot account: its portal id, currency and time zone. Checks the connection works.';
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
        $account = $this->hubspot($context, $config, 'GET', '/account-info/v3/details');

        return ['portal_id' => $account['portalId'] ?? null, 'currency' => $account['companyCurrency'] ?? null, 'time_zone' => $account['timeZone'] ?? null, 'data_hosting_location' => $account['dataHostingLocation'] ?? null];
    }
}
