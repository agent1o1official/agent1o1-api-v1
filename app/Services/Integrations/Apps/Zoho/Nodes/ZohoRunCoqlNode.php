<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Zoho\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_run_coql', category: 'zoho')]
class ZohoRunCoqlNode extends AbstractZohoNode
{
    public function name(): string
    {
        return 'Zoho CRM: Run COQL Query';
    }

    public function description(): string
    {
        return 'Runs a COQL query (Zoho\'s SQL-like language) and returns the records it finds. Without a LIMIT it follows the pages up to the limit.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::textarea('COQL query', 'e.g. select id, Last_Name from Contacts where Email like \'%@acme.com\'. Reading only; a WHERE is required by Zoho.'),
                'limit' => Field::integer('Max results', null, 100, 1, 2000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $select = $this->requiredString($config, 'query', 'The query');

        if (! preg_match('/^\s*select\s/i', $select)) {
            throw new InvalidArgumentException('The query must start with select.');
        }

        $limit = $this->limit($config, 100);
        $records = preg_match('/\blimit\b/i', $select) === 1
            ? array_values(array_filter((array) ($this->zoho($context, $config, 'POST', '/coql', [], ['select_query' => $select])['data'] ?? []), is_array(...)))
            : $this->coql($context, $config, $select, $limit);

        return ['records' => array_map($this->shapeRecord(...), Cast::rows($records)), 'count' => count($records)];
    }
}
