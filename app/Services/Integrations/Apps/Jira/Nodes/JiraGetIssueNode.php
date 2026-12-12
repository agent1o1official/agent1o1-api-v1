<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_get_issue', category: 'jira')]
class JiraGetIssueNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: Get Issue';
    }

    public function description(): string
    {
        return 'Gets one issue with its details, and optionally its comments, attachments and other fields.';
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
                'include_comments' => Field::boolean('Include comments'),
                'extra_fields' => Field::advanced(Field::text('Other fields', 'Comma-separated field ids to include as "custom_fields", e.g. customfield_10016.', 'customfield_10016')),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $key = $this->issueKey($config);
        $extra = $this->csv($config['extra_fields'] ?? null);

        $issue = $this->request($context, $config, 'GET', '/issue/'.rawurlencode($key), ['fields' => implode(',', [self::ISSUE_FIELDS, 'attachment', ...$extra])]);
        $fields = (array) ($issue['fields'] ?? []);

        $shaped = $this->shapeIssue(Cast::array($issue), $this->site($context, $config)['url']);
        $shaped['attachments'] = array_values(array_map(fn (array $file): array => $this->shapeAttachment(Cast::array($file)), array_filter((array) ($fields['attachment'] ?? []), is_array(...))));
        $shaped['custom_fields'] = array_combine($extra, array_map(fn (string $id): mixed => $this->simplify($fields[$id] ?? null), $extra));

        if (($config['include_comments'] ?? false) === true) {
            $comments = $this->listPages($context, $config, '/issue/'.rawurlencode($key).'/comment', ['orderBy' => 'created'], 'comments', 100);
            $shaped['comments'] = array_map($this->shapeComment(...), $comments);
        }

        return $shaped;
    }
}
