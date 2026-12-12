<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_update_comment', category: 'linear')]
class LinearUpdateCommentNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Update Comment';
    }

    public function description(): string
    {
        return 'Changes the text of a comment.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Write;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['comment_id', 'body'],
            'properties' => [
                ...$this->credentialFields(),
                'comment_id' => Field::text('Comment id', 'The "id" of a comment from List Comments or Create Comment.'),
                'body' => Field::textarea('Comment', 'The new text. Markdown is supported.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $data = $this->graphql($context, $config, 'mutation($id: String!, $input: CommentUpdateInput!) { commentUpdate(id: $id, input: $input) { success comment { '.self::COMMENT_FIELDS.' } } }', [
            'id' => $this->requiredString($config, 'comment_id', 'The comment id'),
            'input' => ['body' => $this->requiredString($config, 'body', 'The comment')],
        ]);
        $this->assertSucceeded($data, 'commentUpdate', 'update the comment');

        return $this->shapeComment(Cast::array(data_get($data, 'commentUpdate.comment')));
    }
}
