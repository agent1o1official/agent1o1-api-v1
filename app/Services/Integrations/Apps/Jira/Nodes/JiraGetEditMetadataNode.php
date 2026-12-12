<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_edit_metadata', category: 'jira')]
class JiraGetEditMetadataNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Edit Metadata';
    }

    public function description(): string
    {
        return 'Lists the fields an issue can be edited with, and the values each allows.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),
                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $fields = [];

        foreach ($this->editMeta($context, $config, $this->issueKey($config)) as $id => $field) {
            $fields[] = [
                'id' => Cast::string($id),
                'name' => $field['name'] ?? null,
                'required' => $field['required'] ?? false,
                'type' => data_get($field, 'schema.type'),
                'operations' => array_values((array) ($field['operations'] ?? [])),
                'allowed_values' => array_values(array_slice(array_map(fn (mixed $value): mixed => is_array($value) ? ($value['name'] ?? $value['value'] ?? $value['id'] ?? null) : $value, (array) ($field['allowedValues'] ?? [])), 0, 50)),
            ];
        }

        return ['fields' => $fields, 'count' => count($fields)];
    }
}
