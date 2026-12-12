<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use RuntimeException;

#[AsNode(type: 'monday_get_item', category: 'monday')]
class MondayGetItemNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Get Item';
    }

    public function description(): string
    {
        return 'Reads one item with its column values, keyed by column title and by id.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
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
        $found = $this->monday($context, $config, 'query ($ids: [ID!]) { items(ids: $ids) { '.self::ITEM_FIELDS.' } }', ['ids' => [$this->numericId($config, 'item_id', 'The item')]]);
        $item = Cast::array(data_get($found, 'items.0') ?? throw new RuntimeException('monday.com error: that item was not found, or the token cannot see it.'));

        return $this->shapeItem(Cast::array($item));
    }
}
