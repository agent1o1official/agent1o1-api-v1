<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_list_fields', category: 'zoho')]
class ZohoListFieldsNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: List Fields';
    }

    public function description(): string
    {
        return 'Lists a module\'s fields with their API names, types and picklist values.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['module'],
            'properties' => [
                ...$this->credentialFields(),
                'module' => Field::dynamic('Module', 'zoho.modules', null, 'Leads', allowCustom: true),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $module = $this->apiName(Cast::string($config['module'] ?? ''));
        $fields = array_values(array_filter((array) ($this->zoho($context, $config, 'GET', '/settings/fields', ['module' => $module])['fields'] ?? []), is_array(...)));

        return ['fields' => array_map(fn (array $field): array => ['api_name' => $field['api_name'] ?? null, 'label' => $field['field_label'] ?? null, 'type' => $field['data_type'] ?? null, 'required' => (bool) ($field['system_mandatory'] ?? false), 'values' => array_values(array_map(fn (array $value): string => Cast::string($value['actual_value'] ?? $value['display_value'] ?? ''), array_filter((array) ($field['pick_list_values'] ?? []), is_array(...))))], $fields), 'count' => count($fields)];
    }
}
