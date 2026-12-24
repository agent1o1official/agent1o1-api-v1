<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\BraveSearch\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brave_search_web', category: 'brave_search')]
class BraveSearchWebNode extends AbstractBraveSearchNode
{
    public function name(): string
    {
        return 'Brave Search: Search Web';
    }

    public function description(): string
    {
        return 'Searches the web and returns the top results: title, address and a short description of each.';
    }

    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['query'], 'properties' => $this->searchFields()];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = $this->searchQuery($config);
        $body = $this->call($context, $config, 'GET', self::API_URL.'/web/search', query: $query);

        return $this->shape(Cast::rows(data_get($body, 'web.results')), Cast::string(data_get($query, 'q')));
    }
}
