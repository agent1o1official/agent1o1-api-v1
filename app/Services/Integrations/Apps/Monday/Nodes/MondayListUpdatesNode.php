<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_list_updates', category: 'monday')]
class MondayListUpdatesNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: List Updates';
    }

    public function description(): string
    {
        return 'Lists the updates (comments) on an item, newest first.';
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
                'limit' => Field::integer('Max results', null, 25, 1, 100),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $found = $this->monday($context, $config, 'query ($ids: [ID!], $limit: Int) { items(ids: $ids) { updates(limit: $limit) { id text_body created_at creator { name } } } }', ['ids' => [$this->numericId($config, 'item_id', 'The item')], 'limit' => $this->limit($config, 25, 100)]);
        $updates = array_values(array_filter(Cast::array(data_get($found, 'items.0.updates') ?? []), is_array(...)));

        return ['updates' => array_map(fn (array $update): array => ['id' => isset($update['id']) ? Cast::string($update['id']) : null, 'text' => $update['text_body'] ?? null, 'created_at' => $update['created_at'] ?? null, 'author' => data_get($update, 'creator.name')], $updates), 'count' => count($updates)];
    }
}
