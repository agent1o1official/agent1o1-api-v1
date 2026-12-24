<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\BraveSearch\Nodes;

use App\Data\Integrations\NodeContext;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'brave_search_news', category: 'brave_search')]
class BraveSearchNewsNode extends AbstractBraveSearchNode
{
    public function name(): string
    {
        return 'Brave Search: Search News';
    }

    public function description(): string
    {
        return 'Searches recent news articles and returns the headlines, addresses, sources and how old each is.';
    }

    public function configSchema(): array
    {
        return ['type' => 'object', 'required' => ['query'], 'properties' => $this->searchFields()];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $query = $this->searchQuery($config);
        $body = $this->call($context, $config, 'GET', self::API_URL.'/news/search', query: $query);

        return $this->shape(Cast::rows($body['results'] ?? []), Cast::string($query['q']));
    }
}
