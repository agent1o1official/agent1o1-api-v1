<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_delete_block', category: 'notion')]
class NotionDeleteBlockNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Delete Block';
    }

    public function description(): string
    {
        return 'Deletes a block (moves it to the trash).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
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
        $blockId = $this->id($config, 'block', 'The block');
        $this->delete($context, "/blocks/{$blockId}", $config);

        return ['id' => $blockId, 'deleted' => true];
    }
}
