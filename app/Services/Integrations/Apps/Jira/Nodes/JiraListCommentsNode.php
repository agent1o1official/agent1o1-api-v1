<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_comments', category: 'jira')]
class JiraListCommentsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Comments';
    }

    public function description(): string
    {
        return 'Lists the comments on an issue.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['issue'],
            'properties' => [
                ...$this->credentialFields(),
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'newest_first' => Field::boolean('Newest first'),
                'limit' => Field::integer('Max results', null, 50, 1, 500),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $comments = $this->listPages($context, $config, '/issue/'.rawurlencode($this->issueKey($config)).'/comment', ['orderBy' => ($config['newest_first'] ?? false) === true ? '-created' : 'created'], 'comments', $this->limit($config, 50, 500));

        return ['comments' => array_map($this->shapeComment(...), $comments), 'count' => count($comments)];
    }
}
