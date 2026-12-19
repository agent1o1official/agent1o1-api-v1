<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_search_cards', category: 'trello')]
class TrelloSearchCardsNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Search Cards';
    }

    public function description(): string
    {
        return 'Finds cards by words in their title, description or comments, optionally on certain boards.';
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
                'query' => Field::text('Search', 'Words to find. Trello also takes operators like @ada, #label, list:"Done" and is:open.', 'launch'),
                'board_ids' => Field::advanced(Field::dynamic('Only on boards', 'trello.boards', null, 'Marketing', multiple: true, type: 'array')),
                'limit' => Field::integer('Max results', null, 25, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $boards = $this->ids($config['board_ids'] ?? [], 'A board');
        $found = $this->trello($context, $config, 'GET', '/search', [
            'query' => $this->requiredString($config, 'query', 'The search'),
            'modelTypes' => 'cards',
            'idBoards' => $boards === [] ? 'mine' : implode(',', $boards),
            'cards_limit' => $this->limit($config, 25),
            'card_fields' => 'id,name,desc,shortUrl,idList,idBoard,due,dueComplete,closed,idLabels,idMembers,dateLastActivity',
        ]);
        $cards = array_values(array_filter((array) ($found['cards'] ?? []), is_array(...)));

        return ['cards' => array_map($this->shapeCard(...), Cast::rows($cards)), 'count' => count($cards)];
    }
}
