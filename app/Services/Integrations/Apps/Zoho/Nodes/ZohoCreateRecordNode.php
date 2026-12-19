<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_create_record', category: 'zoho')]
class ZohoCreateRecordNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Create Record (any module)';
    }

    public function description(): string
    {
        return 'Creates a record in any module, standard or custom, from a JSON map of fields.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['module', 'fields'],
            'properties' => [
                ...$this->credentialFields(),
                'module' => Field::dynamic('Module', 'zoho.modules', null, 'Leads', allowCustom: true),
                'fields' => Field::json('Fields (JSON)', 'By API name, e.g. {"Last_Name": "Lovelace", "Company": "Acme"}. A lookup is {"id": "…"}.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $module = $this->apiName(Cast::string($config['module'] ?? ''));
        $fields = $this->writeFields($config, []);

        if ($fields === []) {
            throw new InvalidArgumentException('Give at least one field.');
        }

        $row = $this->written($this->zoho($context, $config, 'POST', "/{$module}", [], ['data' => [$fields]]));

        return ['id' => data_get($row, 'details.id'), 'module' => $module];
    }
}
