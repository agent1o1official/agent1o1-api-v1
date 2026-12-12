<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_lists', category: 'activecampaign')]
class ActiveCampaignListListsNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Lists';
    }

    public function description(): string
    {
        return 'Lists the account\'s lists.';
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
        $lists = $this->listAll($context, $config, '/lists', 'lists', [], 1000);

        return ['lists' => array_map(fn (array $list): array => ['id' => Cast::int($list['id']), 'name' => $list['name'] ?? null, 'string_id' => $list['stringid'] ?? null, 'created_at' => $this->iso($list['cdate'] ?? null)], $lists), 'count' => count($lists)];
    }
}
