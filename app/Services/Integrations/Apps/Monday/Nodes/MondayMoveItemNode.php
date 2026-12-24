<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_move_item', category: 'monday')]
class MondayMoveItemNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Move Item to Group';
    }

    public function description(): string
    {
        return 'Moves an item to another group of its board.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['item_id', 'group_id'],
            'properties' => [
                ...$this->credentialFields(),
                'board_id' => $this->boardField(),
                'item_id' => Field::text('Item', 'The item id, from Create Item or List Items.', '1234567890'),
                'group_id' => $this->groupField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $item = (array) ($this->monday($context, $config, 'mutation ($item: ID!, $group: String!) { move_item_to_group(item_id: $item, group_id: $group) { id } }', ['item' => $this->numericId($config, 'item_id', 'The item'), 'group' => $this->shortId($config, 'group_id', 'The group')])['move_item_to_group'] ?? []);

        return ['moved' => true, 'item_id' => isset($item['id']) ? Cast::string($item['id']) : trim(Cast::string($config['item_id'])), 'group_id' => trim(Cast::string($config['group_id']))];
    }
}
