<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_archive_item', category: 'monday')]
class MondayArchiveItemNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Archive Item';
    }

    public function description(): string
    {
        return 'Archives an item. It can be restored from the board\'s archive for 30 days.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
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

        $this->monday($context, $config, 'mutation ($item: ID!) { archive_item(item_id: $item) { id } }', ['item' => $id]);

        return ['archived' => true, 'item_id' => $id];
    }
}
