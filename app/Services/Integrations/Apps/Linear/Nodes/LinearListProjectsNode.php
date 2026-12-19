<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_list_projects', category: 'linear')]
class LinearListProjectsNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: List Projects';
    }

    public function description(): string
    {
        return 'Lists projects, optionally of one team, with a name or a status.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => [],
            'properties' => [
                ...$this->credentialFields(),
                'team' => Field::dynamic('Team', 'linear.teams', 'Only projects this team works on. Leave empty for every team.', 'Engineering'),
                'query' => Field::text('Name contains', 'Only projects whose name has this text.'),
                'status' => Field::text('Status', 'Only projects with this status, e.g. Planned, Started or Completed.', 'Started'),
                'limit' => Field::integer('Max results', null, 25, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $teamId = $this->resolveId($context, $config, 'team', $config['team'] ?? null);

        $filter = array_filter([
            'accessibleTeams' => $teamId === null ? null : ['some' => ['id' => ['eq' => $teamId]]],
            'name' => filled($config['query'] ?? null) ? ['containsIgnoreCase' => Cast::string($config['query'])] : null,
        ], fn (mixed $value): bool => $value !== null);

        $projects = $this->listAll(
            $context,
            $config,
            'query($filter: ProjectFilter, $first: Int, $after: String) { projects(filter: $filter, first: $first, after: $after) { nodes { '.self::PROJECT_FIELDS.' } pageInfo { hasNextPage endCursor } } }',
            ['filter' => $filter ?: null],
            'projects',
            $this->limit($config, 25),
        );

        $projects = array_map($this->shapeProject(...), $projects);

        if (filled($config['status'] ?? null)) {
            $status = strtolower(trim(Cast::string($config['status'])));
            $projects = array_values(array_filter($projects, fn (array $project): bool => strtolower(Cast::string($project['status'])) === $status));
        }

        return ['projects' => $projects, 'count' => count($projects)];
    }
}
