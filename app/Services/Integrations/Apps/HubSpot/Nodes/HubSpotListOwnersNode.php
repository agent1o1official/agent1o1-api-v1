<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_list_owners', category: 'hubspot')]
class HubSpotListOwnersNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: List Owners';
    }

    public function description(): string
    {
        return 'Lists the HubSpot users who can own records, with their ids.';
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
        $owners = [];
        $after = null;

        do {
            $page = $this->hubspot($context, $config, 'GET', '/crm/v3/owners', ['limit' => 100, 'after' => $after]);
            array_push($owners, ...array_values(array_filter((array) ($page['results'] ?? []), is_array(...))));
            $after = data_get($page, 'paging.next.after');
        } while ($after !== null && count($owners) < 1000);

        return ['owners' => array_map(fn (array $owner): array => ['id' => isset($owner['id']) ? Cast::string($owner['id']) : null, 'user_id' => $owner['userId'] ?? null, 'email' => $owner['email'] ?? null, 'name' => trim(Cast::string($owner['firstName'] ?? '').' '.Cast::string($owner['lastName'] ?? '')) ?: null], $owners), 'count' => count($owners)];
    }
}
