<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_list_boards', category: 'monday')]
class MondayListBoardsNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: List Boards';
    }

    public function description(): string
    {
        return 'Lists the boards, most recently used first.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $boards = array_values(array_filter((array) ($this->monday($context, $config, 'query ($limit: Int) { boards(limit: $limit, state: active, order_by: used_at) { id name description board_kind workspace { id name } } }', ['limit' => $this->limit($config, 50, 500)])['boards'] ?? []), is_array(...)));

        return ['boards' => array_map(fn (array $board): array => ['id' => isset($board['id']) ? Cast::string($board['id']) : null, 'name' => $board['name'] ?? null, 'description' => $board['description'] ?? null, 'kind' => $board['board_kind'] ?? null, 'workspace' => data_get($board, 'workspace.name')], $boards), 'count' => count($boards)];
    }
}
