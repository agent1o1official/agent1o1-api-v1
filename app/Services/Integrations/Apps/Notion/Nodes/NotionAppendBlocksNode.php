<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'notion_append_blocks', category: 'notion')]
class NotionAppendBlocksNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Append Content';
    }

    public function description(): string
    {
        return 'Adds text blocks to the end of a page (or after a given block).';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['page'],
            'properties' => [
                ...$this->credentialFields(),
                'page' => Field::dynamic('Page or block', 'notion.pages', 'Pick a page, or paste the link or id of a page or block.'),
                'content' => Field::textarea('Content', 'Plain text. Every line becomes a block of the type below.'),
                'block_type' => Field::select('Block type', $this->blockTypeChoices(), default: 'paragraph'),
                'blocks' => Field::json('Blocks (JSON)', 'Notion block objects, used instead of the content above for anything richer (tables, images, columns).', 'array'),
                'after' => Field::advanced(Field::text('After block', 'The id of the block to add them after. Empty adds them at the end.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $blocks = Cast::rows($this->jsonField($config, 'blocks', 'Blocks'));
        $type = Cast::string($config['block_type'] ?? 'paragraph');

        if ($blocks === []) {
            $blocks = $this->blocksFromText(Cast::string($config['content'] ?? ''), array_key_exists($type, $this->blockTypeChoices()) ? $type : 'paragraph');
        }

        if ($blocks === []) {
            throw new InvalidArgumentException('Notion: give some content or blocks to add.');
        }

        $parentId = $this->id($config, 'page', 'The page');
        $after = filled($config['after'] ?? null) ? $this->id($config, 'after', 'The block to add after') : null;

        $this->appendInChunks($context, $parentId, $config, $blocks, $after);

        return ['parent_id' => $parentId, 'added' => count($blocks)];
    }
}
