<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\ZohoBooks\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'zoho_books_create_item', category: 'zoho_books')]
class ZohoBooksCreateItemNode extends AbstractZohoBooksNode
{
    public function name(): string
    {
        return 'Zoho Books: Create Item';
    }

    public function description(): string
    {
        return 'Adds a product or service with its price.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name', 'rate'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'Consulting hour'),
                'rate' => Field::text('Price', null, '120.00'),
                'description' => Field::advanced(Field::textarea('Description')),
                'sku' => Field::advanced(Field::text('SKU')),
                'unit' => Field::advanced(Field::text('Unit', null, 'hr')),
                'type' => Field::advanced(Field::select('Type', ['service' => 'Service', 'goods' => 'Goods'], null, 'service')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $rate = Cast::string($config['rate'] ?? '');

        if (! is_numeric($rate) || Cast::float($rate) < 0) {
            throw new InvalidArgumentException('The price must be a number.');
        }

        $item = $this->books($context, $config, 'POST', '/items', [], array_filter([
            'name' => $this->requiredString($config, 'name', 'The name'),
            'rate' => Cast::float($rate),
            'description' => filled($config['description'] ?? null) ? Cast::string($config['description']) : null,
            'sku' => filled($config['sku'] ?? null) ? trim(Cast::string($config['sku'])) : null,
            'unit' => filled($config['unit'] ?? null) ? trim(Cast::string($config['unit'])) : null,
            'product_type' => ($config['type'] ?? 'service') === 'goods' ? 'goods' : 'service',
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeItem(Cast::array($item['item'] ?? []));
    }
}
