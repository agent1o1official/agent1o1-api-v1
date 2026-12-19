<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Contracts\Integrations\SupportsTriggerMode;
use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\ActsAsTrigger;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_deals', category: 'activecampaign')]
class ActiveCampaignListDealsNode extends AbstractActiveCampaignNode implements SupportsTriggerMode
{
    use ActsAsTrigger;

    public function name(): string
    {
        return 'ActiveCampaign: List Deals';
    }

    public function description(): string
    {
        return 'Lists deals, newest first, optionally of a pipeline, stage or status. As a trigger it starts the flow for each new deal.';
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
                'pipeline_id' => Field::dynamic('Pipeline', 'activecampaign.pipelines', 'Pick a pipeline.', 'Sales', type: 'integer'),
                'status' => Field::select('Status', ['any' => 'Any', 'open' => 'Open', 'won' => 'Won', 'lost' => 'Lost'], null, 'any'),
                'limit' => Field::integer('Max results', null, 50, 1, 10000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = ['open' => 0, 'won' => 1, 'lost' => 2][Cast::string($config['status'] ?? 'any')] ?? null;
        $deals = $this->listAll($context, $config, '/deals', 'deals', [
            'filters[group]' => is_numeric($config['pipeline_id'] ?? null) ? Cast::int($config['pipeline_id']) : null,
            'filters[status]' => $status,
            'orders[cdate]' => 'DESC',
        ], $this->limit($config, 50, 10000));

        return ['deals' => array_map($this->shapeDeal(...), $deals), 'count' => count($deals)];
    }

    protected function triggerItemsPath(): ?string
    {
        return 'deals';
    }

    public function triggerName(): string
    {
        return 'ActiveCampaign: New deal';
    }

    public function triggerDescription(): string
    {
        return 'Starts the flow when a deal is created in ActiveCampaign.';
    }

    public function triggerReadConfig(array $config): array
    {
        return [...$config, 'limit' => 200];
    }

    public function triggerListsNewestFirst(): bool
    {
        return true;
    }
}
