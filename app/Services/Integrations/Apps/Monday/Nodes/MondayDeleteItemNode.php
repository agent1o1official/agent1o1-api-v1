<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_delete_item', category: 'monday')]
class MondayDeleteItemNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Delete Item';
    }

    public function description(): string
    {
        return 'Deletes an item. monday.com keeps it in the trash for 30 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['item_id'],
            'properties' => [
                ...$this->credentialFields(),
                'item_id' => Field::text('Item', 'The item id, from Create Item or List Items.', '1234567890'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->numericId($config, 'item_id', 'The item');

        $this->monday($context, $config, 'mutation ($item: ID!) { delete_item(item_id: $item) { id } }', ['item' => $id]);

        return ['deleted' => true, 'item_id' => $id];
    }
}
