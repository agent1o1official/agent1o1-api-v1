<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'notion_list_comments', category: 'notion')]
class NotionListCommentsNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: List Comments';
    }

    public function description(): string
    {
        return 'Lists the open comments on a page or block, oldest first.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['page'],
            'properties' => [
                ...$this->credentialFields(),
                'page' => Field::dynamic('Page or block', 'notion.pages', 'Pick a page, or paste the link or id of a page or block.'),
                'limit' => Field::integer('Limit', 'The most comments to return (up to 500).', 100, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $comments = array_map($this->shapeComment(...), $this->list($context, 'get', '/comments', $config, ['block_id' => $this->id($config, 'page', 'The page')], max(1, min(500, Cast::int($config['limit'] ?? 100)))));

        return ['comments' => $comments, 'count' => count($comments)];
    }
}
