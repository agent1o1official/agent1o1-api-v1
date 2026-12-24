<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_get_me', category: 'linear')]
class LinearGetMeNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Get Current User';
    }

    public function description(): string
    {
        return 'Gets the person the Linear account belongs to, and their organization.';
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
        $viewer = (array) ($this->graphql($context, $config, 'query { viewer { id name displayName email active admin url organization { id name urlKey } } }')['viewer'] ?? []);

        return [...$this->shapeUser(Cast::array($viewer)), 'organization' => data_get($viewer, 'organization.name'), 'organization_id' => data_get($viewer, 'organization.id'), 'organization_key' => data_get($viewer, 'organization.urlKey')];
    }
}
