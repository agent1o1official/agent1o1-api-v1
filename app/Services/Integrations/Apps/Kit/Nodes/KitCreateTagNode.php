<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Kit\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'kit_create_tag', category: 'kit')]
class KitCreateTagNode extends AbstractKitNode
{
    public function name(): string
    {
        return 'Kit: Create Tag';
    }

    public function description(): string
    {
        return 'Creates a tag (or returns the one that already has that name).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['name'],
            'properties' => [
                ...$this->credentialFields(),
                'name' => Field::text('Name', null, 'customer'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $tag = (array) (data_get((array) $this->kit($context, $config, 'POST', '/tags', ['name' => $this->requiredString($config, 'name', 'The name')]), 'tag') ?? []);

        return ['id' => $tag['id'] ?? null, 'name' => $tag['name'] ?? null, 'created_at' => $tag['created_at'] ?? null];
    }
}
