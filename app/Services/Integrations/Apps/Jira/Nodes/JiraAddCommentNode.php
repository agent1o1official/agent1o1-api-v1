<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_add_comment', category: 'jira')]
class JiraAddCommentNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Add Comment';
    }

    public function description(): string
    {
        return 'Adds a comment to an issue. On a Service Management issue it can be internal (not shown to the customer).';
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
                ...$this->siteFields(),

                'issue' => Field::text('Issue', 'The issue key, e.g. APP-123.', 'APP-123'),
                'body' => Field::textarea('Comment', 'Markdown is supported.'),
                'internal' => Field::boolean('Internal note', 'Service Management only: hide it from the customer.'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $comment = $this->request($context, $config, 'POST', '/issue/'.rawurlencode($this->issueKey($config)).'/comment', [], array_filter([
            'body' => JiraAdf::fromMarkdown($this->requiredString($config, 'body', 'The comment')),
            'properties' => ($config['internal'] ?? false) === true ? [['key' => 'sd.public.comment', 'value' => ['internal' => true]]] : null,
        ], fn (mixed $value): bool => $value !== null));

        return $this->shapeComment(Cast::array($comment));
    }
}
