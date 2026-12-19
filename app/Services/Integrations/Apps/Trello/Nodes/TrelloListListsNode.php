<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_list_lists', category: 'trello')]
class TrelloListListsNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: List Lists on a Board';
    }

    public function description(): string
    {
        return 'Lists the lists (columns) of a board in order.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['board_id'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'include_archived' => Field::advanced(Field::boolean('Include archived lists', null, false)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $lists = $this->trello($context, $config, 'GET', '/boards/'.$this->id($config, 'board_id', 'The board').'/lists', ['filter' => ($config['include_archived'] ?? false) ? 'all' : 'open', 'fields' => 'id,name,closed,pos']);

        return ['lists' => array_map(fn (array $list): array => ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'archived' => (bool) ($list['closed'] ?? false), 'position' => $list['pos'] ?? null], array_values(array_filter($lists, is_array(...)))), 'count' => count($lists)];
    }
}
