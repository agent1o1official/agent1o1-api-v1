<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Pipedrive\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'pipedrive_list_deals', category: 'pipedrive')]
class PipedriveListDealsNode extends AbstractPipedriveNode
{
    public function name(): string
    {
        return 'Pipedrive: List Deals';
    }

    public function description(): string
    {
        return 'Lists deals, newest first.';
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
                'status' => Field::advanced(Field::select('Show', ['any' => 'All', 'open' => 'Open', 'won' => 'Won', 'lost' => 'Lost'], null, 'any')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $status = in_array($config['status'] ?? 'any', ['open', 'won', 'lost'], true) ? $config['status'] : 'any';
        $records = $this->listAll($context, $config, '/deals', ['status' => $status === 'any' ? 'all_not_deleted' : $status, 'sort' => 'add_time DESC'], $this->limit($config, 50));

        return ['deals' => array_map($this->shapeRecord(...), Cast::rows($records)), 'count' => count($records)];
    }
}
