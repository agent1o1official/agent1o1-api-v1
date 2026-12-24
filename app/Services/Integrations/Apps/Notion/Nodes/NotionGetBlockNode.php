<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_get_block', category: 'notion')]
class NotionGetBlockNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Get Block';
    }

    public function description(): string
    {
        return 'Gets one block of a page.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['block'],
            'properties' => [
                ...$this->credentialFields(),
                'block' => Field::text('Block', 'The id (or link) of the block.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        return $this->shapeBlock($this->get($context, '/blocks/'.$this->id($config, 'block', 'The block'), $config));
    }
}
