<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Klaviyo\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'klaviyo_list_metrics', category: 'klaviyo')]
class KlaviyoListMetricsNode extends AbstractKlaviyoNode
{
    public function name(): string
    {
        return 'Klaviyo: List Metrics';
    }

    public function description(): string
    {
        return 'Lists the account\'s metrics (the kinds of event it records, like Placed Order).';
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
        [$metrics] = $this->listAll($context, $config, '/metrics', [], 1000, 200);

        return ['metrics' => array_map(fn (array $metric): array => ['id' => $metric['id'] ?? null, 'name' => data_get($metric, 'attributes.name'), 'integration' => data_get($metric, 'attributes.integration.name'), 'created_at' => data_get($metric, 'attributes.created')], $metrics), 'count' => count($metrics)];
    }
}
