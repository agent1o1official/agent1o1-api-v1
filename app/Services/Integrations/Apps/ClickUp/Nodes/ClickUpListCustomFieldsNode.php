<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ClickUp\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'clickup_list_custom_fields', category: 'clickup')]
class ClickUpListCustomFieldsNode extends AbstractClickUpNode
{
    public function name(): string
    {
        return 'ClickUp: List Custom Fields';
    }

    public function description(): string
    {
        return 'Lists the custom fields available on a list, with their ids and types.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['list_id'],
            'properties' => [
                ...$this->credentialFields(),
                'workspace_id' => $this->workspaceField(),
                ...$this->locationFields(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $fields = array_values(array_filter((array) ($this->clickup($context, $config, 'GET', '/list/'.$this->numericId($config, 'list_id', 'The list').'/field')['fields'] ?? []), is_array(...)));

        return ['fields' => array_map(fn (array $field): array => ['id' => $field['id'] ?? null, 'name' => $field['name'] ?? null, 'type' => $field['type'] ?? null, 'options' => array_values(array_map(fn (array $option): array => ['id' => $option['id'] ?? null, 'name' => $option['name'] ?? $option['label'] ?? null], array_filter(Cast::rows(data_get($field, 'type_config.options') ?? []), is_array(...))))], $fields), 'count' => count($fields)];
    }
}
