<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_list_cycles', category: 'linear')]
class LinearListCyclesNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: List Cycles';
    }

    public function description(): string
    {
        return 'Lists the cycles (sprints) of a team, newest first.';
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
                'team' => Field::dynamic('Team', 'linear.teams', 'Only this team\'s cycles. Leave empty for every team.', 'Engineering'),
                'limit' => Field::integer('Max results', null, 25, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $teamId = $this->resolveId($context, $config, 'team', $config['team'] ?? null);

        $cycles = $this->listAll(
            $context,
            $config,
            'query($filter: CycleFilter, $first: Int, $after: String) { cycles(filter: $filter, first: $first, after: $after, orderBy: createdAt) { nodes { id number name startsAt endsAt completedAt team { id key name } } pageInfo { hasNextPage endCursor } } }',
            ['filter' => $teamId === null ? null : ['team' => ['id' => ['eq' => $teamId]]]],
            'cycles',
            $this->limit($config, 25),
        );

        return ['cycles' => array_map(fn (array $cycle): array => ['id' => $cycle['id'] ?? null, 'number' => $cycle['number'] ?? null, 'name' => $cycle['name'] ?? null, 'starts_at' => $cycle['startsAt'] ?? null, 'ends_at' => $cycle['endsAt'] ?? null, 'completed_at' => $cycle['completedAt'] ?? null, 'team' => data_get($cycle, 'team.name'), 'team_key' => data_get($cycle, 'team.key')], $cycles), 'count' => count($cycles)];
    }
}
