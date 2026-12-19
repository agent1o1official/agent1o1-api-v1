<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Monday\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'monday_add_update', category: 'monday')]
class MondayAddUpdateNode extends AbstractMondayNode
{
    public function name(): string
    {
        return 'monday.com: Add Update';
    }

    public function description(): string
    {
        return 'Posts an update (a comment) on an item.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['item_id', 'text'],
            'properties' => [
                ...$this->credentialFields(),
                'item_id' => Field::text('Item', 'The item id, from Create Item or List Items.', '1234567890'),
                'text' => Field::textarea('Update', 'Plain text or simple HTML.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $update = (array) ($this->monday($context, $config, 'mutation ($item: ID!, $body: String!) { create_update(item_id: $item, body: $body) { id text_body created_at creator { name } } }', ['item' => $this->numericId($config, 'item_id', 'The item'), 'body' => $this->requiredString($config, 'text', 'The update')])['create_update'] ?? []);

        return ['id' => isset($update['id']) ? Cast::string($update['id']) : null, 'item_id' => trim(Cast::string($config['item_id'])), 'text' => $update['text_body'] ?? null, 'created_at' => $update['created_at'] ?? null, 'author' => data_get($update, 'creator.name')];
    }
}
