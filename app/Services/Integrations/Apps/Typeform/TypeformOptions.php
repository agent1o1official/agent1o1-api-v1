<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\Typeform;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * The account's forms (newest first, searched by title on Typeform's side) and
 * workspaces. An EU account's calls go to the EU host, named on the connection.
 */
class TypeformOptions extends HttpOptionsSource
{
    private const int PAGE_SIZE = 50;

    public function sources(): array
    {
        return ['typeform.forms', 'typeform.workspaces'];
    }

    protected function appName(): string
    {
        return 'Typeform';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $host = strtolower(Cast::string($query->credentialData['region'] ?? '')) === 'eu' ? 'https://api.eu.typeform.com' : 'https://api.typeform.com';
        $page = $this->intCursor($query);

        if ($source === 'typeform.workspaces') {
            $body = $this->getJson($query, "{$host}/workspaces", ['page' => $page, 'page_size' => self::PAGE_SIZE, 'search' => $query->search]);

            return new NodeOptionsPage(
                collect(Cast::rows($body['items'] ?? []))->filter(fn (array $item): bool => isset($item['id']))
                    ->map(fn (array $item): NodeOption => new NodeOption(Cast::string(data_get($item, 'id')), data_get($item, 'name'), data_get($item, 'forms.count') !== null ? Cast::string(data_get($item, 'forms.count')).' forms' : null)),
                $page < Cast::int($body['page_count'] ?? 1) ? $page + 1 : null,
            );
        }

        $body = $this->getJson($query, "{$host}/forms", ['page' => $page, 'page_size' => self::PAGE_SIZE, 'search' => $query->search, 'sort_by' => 'last_updated_at', 'order_by' => 'desc']);

        return new NodeOptionsPage(
            collect(Cast::rows($body['items'] ?? []))->filter(fn (array $item): bool => isset($item['id']))
                ->map(fn (array $item): NodeOption => new NodeOption(Cast::string($item['id']), $item['title'] ?? null, $item['id'])),
            $page < Cast::int($body['page_count'] ?? 1) ? $page + 1 : null,
        );
    }
}
