<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_delete_comment', category: 'jira')]
class JiraDeleteCommentNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Delete Comment';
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
            'required' => ['issue', 'comment_id'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'comment_id' => Field::text('Comment id', 'The "id" of a comment from List Comments or Add Comment.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $id = $this->requiredString($config, 'comment_id', 'The comment id');

        $this->request($context, $config, 'DELETE', '/issue/'.rawurlencode($this->issueKey($config)).'/comment/'.rawurlencode($id));

        return ['deleted' => true, 'id' => $id];
    }
}
