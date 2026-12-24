<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Trello\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'trello_create_list', category: 'trello')]
class TrelloCreateListNode extends AbstractTrelloNode
{
    public function name(): string
    {
        return 'Trello: Create List';
    }

    public function description(): string
    {
        return 'Adds a list (column) to a board.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['board_id', 'name'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'name' => Field::text('Name', null, 'In review'),
                'position' => Field::advanced(Field::text('Position', 'top, bottom, or a number. Empty is the bottom.', 'top')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $list = $this->trello($context, $config, 'POST', '/lists', ['name' => $this->requiredString($config, 'name', 'The name'), 'idBoard' => $this->id($config, 'board_id', 'The board'), 'pos' => $this->position($config)]);

        return ['id' => $list['id'] ?? null, 'name' => $list['name'] ?? null, 'board_id' => $list['idBoard'] ?? null];
    }
}
