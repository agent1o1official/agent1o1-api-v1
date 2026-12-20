<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_list_issue_relations', category: 'linear')]
class LinearListIssueRelationsNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: List Issue Relations';
    }

    public function description(): string
    {
        return 'Lists what an issue blocks, what blocks it, and the issues related to or duplicating it.';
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
                'issue' => Field::text('Issue', 'The identifier, e.g. ENG-123, or the issue id.', 'ENG-123'),
                'direction' => Field::select('Show', ['all' => 'All relations', 'blocks' => 'What it blocks', 'blocked_by' => 'What blocks it', 'related' => 'Related issues', 'duplicate' => 'Duplicates'], default: 'all'),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $data = $this->graphql($context, $config, 'query($id: String!) { issue(id: $id) { relations { nodes { id type relatedIssue { id identifier title url state { name } } } } inverseRelations { nodes { id type issue { id identifier title url state { name } } } } } }', ['id' => $this->requiredString($config, 'issue', 'The issue')]);

        $relations = [];

        foreach (Cast::rows(data_get($data, 'issue.relations.nodes') ?? []) as $relation) {
            $relations[] = $this->shapeRelation(data_get($relation, 'id'), Cast::string(data_get($relation, 'type')), Cast::string(data_get($relation, 'type')), Cast::array(data_get($relation, 'relatedIssue') ?? []));
        }

        foreach (Cast::rows(data_get($data, 'issue.inverseRelations.nodes') ?? []) as $relation) {
            $type = Cast::string(data_get($relation, 'type') ?? '');
            $relations[] = $this->shapeRelation(data_get($relation, 'id'), $type, $type === 'blocks' ? 'blocked_by' : $type, Cast::array(data_get($relation, 'issue') ?? []));
        }

        $direction = Cast::string($config['direction'] ?? 'all');

        if ($direction !== 'all') {
            $relations = array_values(array_filter($relations, fn (array $relation): bool => $relation['direction'] === $direction));
        }

        return ['relations' => $relations, 'count' => count($relations)];
    }

    /**
     * @param  array<string, mixed>  $issue
     *
     * @return array<string, mixed>
     */
    private function shapeRelation(mixed $id, string $type, string $direction, array $issue): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'direction' => $direction,
            'issue_id' => $issue['id'] ?? null,
            'issue_identifier' => $issue['identifier'] ?? null,
            'issue_title' => $issue['title'] ?? null,
            'issue_url' => $issue['url'] ?? null,
            'issue_state' => data_get($issue, 'state.name'),
        ];
    }
}
