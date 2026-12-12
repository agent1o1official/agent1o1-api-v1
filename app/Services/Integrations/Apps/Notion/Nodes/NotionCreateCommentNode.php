<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Notion\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;
use InvalidArgumentException;

#[AsNode(type: 'notion_create_comment', category: 'notion')]
class NotionCreateCommentNode extends AbstractNotionNode
{
    public function name(): string
    {
        return 'Notion: Create Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to a page, or replies in a discussion.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                ...$this->credentialFields(),
                'page' => Field::dynamic('Page', 'notion.pages', 'The page to comment on. Pick one, or paste its link or id.'),
                'discussion_id' => Field::advanced(Field::text('Discussion id', 'Reply in this discussion instead of starting a new comment on the page.')),
                'text' => Field::textarea('Comment'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        if (trim(Cast::string($config['text'] ?? '')) === '') {
            throw new InvalidArgumentException('Notion: the comment cannot be empty.');
        }

        $target = filled($config['discussion_id'] ?? null)
            ? ['discussion_id' => $this->id($config, 'discussion_id', 'The discussion')]
            : ['parent' => ['page_id' => $this->id($config, 'page', 'The page')]];

        return $this->shapeComment($this->post($context, '/comments', $config, [...$target, 'rich_text' => $this->richText(Cast::string($config['text']))]));
    }
}
