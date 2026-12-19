<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Salesforce\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'salesforce_run_query', category: 'salesforce')]
class SalesforceRunQueryNode extends AbstractSalesforceNode
{
    public function name(): string
    {
        return 'Salesforce: Run SOQL Query';
    }

    public function description(): string
    {
        return 'Runs a SOQL query and returns the records it finds, following the pages up to the limit.';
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
                'query' => Field::textarea('SOQL query', 'e.g. SELECT Id, Name FROM Account WHERE Industry = \'Retail\' ORDER BY CreatedDate DESC. Reading only; Salesforce refuses anything else.'),
                'limit' => Field::integer('Max results', null, 100, 1, 2000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $soql = $this->requiredString($config, 'query', 'The query');

        if (! preg_match('/^\s*SELECT\s/i', $soql)) {
            throw new InvalidArgumentException('The query must start with SELECT.');
        }

        $records = $this->query($context, $config, $soql, $this->limit($config, 100));

        return ['records' => array_map($this->shapeRecord(...), Cast::rows($records)), 'count' => count($records)];
    }
}
