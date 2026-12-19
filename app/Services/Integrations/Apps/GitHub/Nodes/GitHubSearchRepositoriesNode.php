<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GitHub\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'github_search_repositories', category: 'github')]
class GitHubSearchRepositoriesNode extends AbstractGitHubNode
{
    public function name(): string
    {
        return 'GitHub: Search Repositories';
    }

    public function description(): string
    {
        return 'Searches repositories with GitHub’s search syntax.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['query'],
            'properties' => [
                ...$this->credentialFields(),
                'query' => Field::text('Search', 'GitHub search syntax, e.g. language:php stars:>100 laravel.', 'language:php stars:>100 laravel'),
                'sort' => Field::select('Sort by', ['best-match' => 'Best match', 'stars' => 'Most stars', 'forks' => 'Most forks', 'updated' => 'Recently updated'], null, 'best-match'),
                'per_page' => Field::advanced(Field::integer('Results per page', default: 30, minimum: 1, maximum: 100)),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $result = $this->get($context, '/search/repositories', $config, [
            'q' => $config['query'],
            'sort' => ($config['sort'] ?? 'best-match') === 'best-match' ? null : $config['sort'],
            'per_page' => $config['per_page'] ?? 30,
        ]);

        return ['total' => $result['total_count'] ?? 0, 'items' => $result['items'] ?? []];
    }
}
