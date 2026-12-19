<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ActiveCampaign\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'activecampaign_list_custom_fields', category: 'activecampaign')]
class ActiveCampaignListCustomFieldsNode extends AbstractActiveCampaignNode
{
    public function name(): string
    {
        return 'ActiveCampaign: List Custom Fields';
    }

    public function description(): string
    {
        return 'Lists the contact custom fields with their ids, to use in "custom fields".';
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
        $fields = $this->listAll($context, $config, '/fields', 'fields', [], 1000);

        return ['custom_fields' => array_map(fn (array $field): array => ['id' => Cast::int($field['id']), 'title' => $field['title'] ?? null, 'type' => $field['type'] ?? null, 'required' => Cast::string($field['isrequired'] ?? '0') === '1'], $fields), 'count' => count($fields)];
    }
}
