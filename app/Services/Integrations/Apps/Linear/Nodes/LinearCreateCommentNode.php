<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_create_comment', category: 'linear')]
class LinearCreateCommentNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Create Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to an issue, or a reply to a comment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::External;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'issue' => Field::text('Issue', 'The identifier, e.g. ENG-123, or the issue id.', 'ENG-123'),
                'body' => Field::textarea('Comment', 'Markdown is supported.'),
                'parent_comment' => Field::advanced(Field::text('Reply to comment', 'The "id" of a comment to reply to.')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $input = array_filter([
            'issueId' => $this->issueId($context, $config, $config['issue'] ?? null),
            'body' => $this->requiredString($config, 'body', 'The comment'),
            'parentId' => filled($config['parent_comment'] ?? null) ? Cast::string($config['parent_comment']) : null,
        ], fn (mixed $value): bool => $value !== null);

        $data = $this->graphql($context, $config, 'mutation($input: CommentCreateInput!) { commentCreate(input: $input) { success comment { '.self::COMMENT_FIELDS.' } } }', ['input' => $input]);
        $this->assertSucceeded($data, 'commentCreate', 'add the comment');

        return $this->shapeComment(Cast::array(data_get($data, 'commentCreate.comment')));
    }
}
