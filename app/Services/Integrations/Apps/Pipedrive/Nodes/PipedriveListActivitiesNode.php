<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_activities', category: 'pipedrive')]
class PipedriveListActivitiesNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: List Activities';
    }

    public function description(): string
    {
        return 'Lists activities, newest first.';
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
        $records = $this->listAll($context, $config, '/activities', ['user_id' => 0, 'sort' => 'add_time DESC'], $this->limit($config, 50));

        return ['activities' => array_map($this->shapeRecord(...), Cast::rows($records)), 'count' => count($records)];
    }
}
