<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'hubspot_list_pipelines', category: 'hubspot')]
class HubSpotListPipelinesNode extends AbstractHubSpotNode
{
    public function name(): string
    {
        return 'HubSpot: List Pipelines';
    }

    public function description(): string
    {
        return 'Lists the deal or ticket pipelines with their stages and ids.';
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
                'object' => Field::select('Of', ['deals' => 'Deals', 'tickets' => 'Tickets'], null, 'deals'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $object = ($config['object'] ?? 'deals') === 'tickets' ? 'tickets' : 'deals';
        $pipelines = array_values(array_filter((array) ($this->hubspot($context, $config, 'GET', "/crm/v3/pipelines/{$object}")['results'] ?? []), is_array(...)));

        return ['pipelines' => array_map(fn (array $pipeline): array => ['id' => $pipeline['id'] ?? null, 'label' => $pipeline['label'] ?? null, 'stages' => array_values(array_map(fn (array $stage): array => ['id' => $stage['id'] ?? null, 'label' => $stage['label'] ?? null, 'order' => $stage['displayOrder'] ?? null], array_filter((array) ($pipeline['stages'] ?? []), is_array(...))))], $pipelines), 'count' => count($pipelines)];
    }
}
