<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoCampaigns\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_campaigns_list_lists', category: 'zoho_campaigns')]
class ZohoCampaignsListListsNode extends AbstractZohoCampaignsNode
{
    public function name(): string
    {
        return 'Zoho Campaigns: List Mailing Lists';
    }

    public function description(): string
    {
        return 'Lists the mailing lists with their subscriber counts, and checks the connection works.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $lists = $this->listAll($context, $config, 'getmailinglists', 'list_of_details', ['sort' => 'desc'], $this->limit($config, 50));

        return ['lists' => array_map($this->shapeList(...), $lists), 'count' => count($lists)];
    }
}
