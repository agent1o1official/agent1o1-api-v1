<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_organizations', category: 'pipedrive')]
class PipedriveListOrganizationsNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: List Organizations';
    }

    public function description(): string
    {
        return 'Lists organizations, newest first.';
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
        $records = $this->listAll($context, $config, '/organizations', ['sort' => 'add_time DESC'], $this->limit($config, 50));

        return ['organizations' => array_map($this->shapeRecord(...), Cast::rows($records)), 'count' => count($records)];
    }
}
