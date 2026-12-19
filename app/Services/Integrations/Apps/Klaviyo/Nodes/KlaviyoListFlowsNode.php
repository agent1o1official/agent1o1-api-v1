<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_flows', category: 'klaviyo')]
class KlaviyoListFlowsNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Flows';
    }

    public function description(): string
    {
        return 'Lists the account\'s flows (automations) with their status.';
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
        [$flows] = $this->listAll($context, $config, '/flows', [], 1000, 50);

        return ['flows' => array_map(fn (array $flow): array => ['id' => $flow['id'] ?? null, 'name' => data_get($flow, 'attributes.name'), 'status' => data_get($flow, 'attributes.status'), 'archived' => data_get($flow, 'attributes.archived'), 'trigger_type' => data_get($flow, 'attributes.trigger_type'), 'created_at' => data_get($flow, 'attributes.created')], $flows), 'count' => count($flows)];
    }
}
