<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Jira\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'jira_list_transitions', category: 'jira')]
class JiraListTransitionsNode extends AbstractJiraNode
{
    public function name(): string
    {
        return 'Jira: List Transitions';
    }

    public function description(): string
    {
        return 'Lists the statuses an issue can move to right now, and the transition for each.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $answer = $this->request($context, $config, 'GET', '/issue/'.rawurlencode($this->issueKey($config)).'/transitions');

        $transitions = array_values(array_map(fn (array $transition): array => [
            'id' => $transition['id'] ?? null,
            'name' => $transition['name'] ?? null,
            'to_status' => data_get($transition, 'to.name'),
            'to_status_category' => data_get($transition, 'to.statusCategory.name'),
            'has_screen' => $transition['hasScreen'] ?? null,
        ], array_filter((array) ($answer['transitions'] ?? []), is_array(...))));

        return ['transitions' => $transitions, 'count' => count($transitions)];
    }
}
