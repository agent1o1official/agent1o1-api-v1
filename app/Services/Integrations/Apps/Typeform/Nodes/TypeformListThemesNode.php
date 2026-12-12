<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'typeform_list_themes', category: 'typeform')]
class TypeformListThemesNode extends AbstractTypeformNode
{
    public function name(): string
    {
        return 'Typeform: List Themes';
    }

    public function description(): string
    {
        return 'Lists the themes of the account (colours and fonts) to apply to a form.';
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
                'limit' => Field::integer('Max results', null, 50, 1, 200),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $result = (array) $this->typeform($context, $config, 'GET', '/themes', query: ['page_size' => $this->limit($config, 50, 200)]);
        $items = array_values(array_filter((array) ($result['items'] ?? []), is_array(...)));

        return ['themes' => array_map(fn (array $theme): array => ['id' => $theme['id'] ?? null, 'name' => $theme['name'] ?? null, 'font' => $theme['font'] ?? null, 'visibility' => $theme['visibility'] ?? null], $items), 'count' => count($items)];
    }
}
