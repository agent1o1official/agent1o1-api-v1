<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_delete_comment', category: 'linear')]
class LinearDeleteCommentNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: Delete Comment';
    }

    public function description(): string
    {
        return 'Deletes a comment from an issue.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Destructive;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['comment_id'],
            'properties' => [
                ...$this->credentialFields(),
                'comment_id' => Field::text('Comment id', 'The "id" of a comment from List Comments or Create Comment.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'comment_id', 'The comment id');

        $this->assertSucceeded($this->graphql($context, $config, 'mutation($id: String!) { commentDelete(id: $id) { success } }', ['id' => $id]), 'commentDelete', 'delete the comment');

        return ['deleted' => true, 'id' => $id];
    }
}
