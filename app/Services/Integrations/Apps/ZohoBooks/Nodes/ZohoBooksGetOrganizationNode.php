<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_get_organization', category: 'zoho_books')]
class ZohoBooksGetOrganizationNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Get Organization';
    }

    public function description(): string
    {
        return 'Reads the connected organization and checks the connection works.';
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
        $data = $this->accountData($context, $config);
        $organizations = (array) ($this->books($context, $config, 'GET', '/organizations')['organizations'] ?? []);
        $mine = collect($organizations)->first(fn (mixed $organization): bool => is_array($organization) && Cast::string($organization['organization_id'] ?? '') === trim(Cast::string($data['organization_id'] ?? '')));

        return $mine === null
            ? ['found' => false, 'organization_count' => count($organizations)]
            : ['found' => true, 'id' => Cast::string(data_get($mine, 'organization_id')), 'name' => data_get($mine, 'name'), 'currency' => data_get($mine, 'currency_code'), 'country' => data_get($mine, 'country_code'), 'time_zone' => data_get($mine, 'time_zone')];
    }
}
