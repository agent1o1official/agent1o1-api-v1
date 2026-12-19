<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_pipelines', category: 'activecampaign')]
class ActiveCampaignListPipelinesNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Pipelines';
    }

    public function description(): string
    {
        return 'Lists the deal pipelines with their stages.';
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
        $pipelines = $this->listAll($context, $config, '/dealGroups', 'dealGroups', [], 100);
        $stages = $this->listAll($context, $config, '/dealStages', 'dealStages', [], 1000);

        return ['pipelines' => array_map(fn (array $pipeline): array => [
            'id' => Cast::int($pipeline['id']),
            'name' => $pipeline['title'] ?? null,
            'currency' => $pipeline['currency'] ?? null,
            'stages' => array_values(array_map(fn (array $stage): array => ['id' => Cast::int($stage['id']), 'name' => $stage['title'] ?? null, 'order' => isset($stage['order']) ? Cast::int($stage['order']) : null], array_filter($stages, fn (array $stage): bool => Cast::int($stage['group'] ?? 0) === Cast::int($pipeline['id'])))),
        ], $pipelines), 'count' => count($pipelines)];
    }
}
