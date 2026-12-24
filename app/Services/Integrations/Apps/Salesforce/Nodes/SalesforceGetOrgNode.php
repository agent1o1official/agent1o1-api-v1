<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Credentials\CrmAccessTokens;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'salesforce_get_org', category: 'salesforce')]
class SalesforceGetOrgNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Get Org';
    }

    public function description(): string
    {
        return 'Reads the connected org\'s API usage limits and checks the connection works.';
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
        $limits = $this->salesforce($context, $config, 'GET', '/limits');
        $login = resolve(CrmAccessTokens::class)->salesforce($this->accountData($context, $config));

        return ['instance' => $login['instance'], 'api_requests_max' => data_get($limits, 'DailyApiRequests.Max'), 'api_requests_left' => data_get($limits, 'DailyApiRequests.Remaining')];
    }
}
