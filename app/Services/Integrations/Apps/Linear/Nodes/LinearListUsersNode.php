<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Linear\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'linear_list_users', category: 'linear')]
class LinearListUsersNode extends AbstractLinearNode
{
    public function name(): string
    {
        return 'Linear: List Users';
    }

    public function description(): string
    {
        return 'Lists the people of the workspace, with their emails.';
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
                'query' => Field::text('Name or email contains', 'Only people matching this text.'),
                'include_inactive' => Field::boolean('Include people who left'),
                'limit' => Field::integer('Max results', null, 50, 1, 250),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $filter = array_filter([
            'active' => ($config['include_inactive'] ?? false) === true ? null : ['eq' => true],
            'or' => filled($config['query'] ?? null) ? [['name' => ['containsIgnoreCase' => Cast::string($config['query'])]], ['email' => ['containsIgnoreCase' => Cast::string($config['query'])]]] : null,
        ], fn (mixed $value): bool => $value !== null);

        $users = $this->listAll(
            $context,
            $config,
            'query($filter: UserFilter, $first: Int, $after: String) { users(filter: $filter, first: $first, after: $after) { nodes { id name displayName email active admin url } pageInfo { hasNextPage endCursor } } }',
            ['filter' => $filter ?: null],
            'users',
            $this->limit($config, 50),
        );

        return ['users' => array_map($this->shapeUser(...), $users), 'count' => count($users)];
    }
}
