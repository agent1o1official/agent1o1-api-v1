<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'zoho_books_list_items', category: 'zoho_books')]
class ZohoBooksListItemsNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: List Items';
    }

    public function description(): string
    {
        return 'Lists the products and services you sell.';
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
                'search' => Field::advanced(Field::text('Name contains')),
                'limit' => Field::integer('Max results', null, 50, 1, 1000),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $items = $this->listAll($context, $config, '/items', 'items', array_filter([
            'name_contains' => filled($config['search'] ?? null) ? trim(Cast::string($config['search'])) : null,
        ], fn (mixed $value): bool => $value !== null), $this->limit($config, 50));

        return ['items' => array_map($this->shapeItem(...), $items), 'count' => count($items)];
    }
}
