<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_list_boards', category: 'trello')]
class TrelloListBoardsNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: List Boards';
    }

    public function description(): string
    {
        return 'Lists the boards the member can see.';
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
                'include_closed' => Field::advanced(Field::boolean('Include closed boards', null, false)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $boards = $this->trello($context, $config, 'GET', '/members/me/boards', ['filter' => ($config['include_closed'] ?? false) ? 'all' : 'open', 'fields' => 'id,name,desc,url,closed,idOrganization']);

        return ['boards' => array_map(fn (array $board): array => ['id' => $board['id'] ?? null, 'name' => $board['name'] ?? null, 'description' => $board['desc'] ?? null, 'url' => $board['url'] ?? null, 'closed' => (bool) ($board['closed'] ?? false), 'workspace_id' => $board['idOrganization'] ?? null], array_values(array_filter($boards, is_array(...)))), 'count' => count($boards)];
    }
}
