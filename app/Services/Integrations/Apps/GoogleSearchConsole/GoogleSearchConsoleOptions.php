<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSearchConsole;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * The sites the member has in Search Console. The value is the site URL
 * (`https://example.com/` or `sc-domain:example.com`) the reports take.
 */
class GoogleSearchConsoleOptions extends HttpOptionsSource
{
    private const string SITES_URL = 'https://www.googleapis.com/webmasters/v3/sites';

    public function sources(): array
    {
        return ['google_search_console.sites'];
    }

    protected function appName(): string
    {
        return 'Google Search Console';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->getJson($query, self::SITES_URL);

        $options = collect(Cast::rows($body['siteEntry'] ?? []))
            ->filter(fn (array $site): bool => isset($site['siteUrl']) && $query->matches(Cast::string($site['siteUrl'])))
            ->map(fn (array $site): NodeOption => new NodeOption(
                Cast::string($site['siteUrl']),
                null,
                isset($site['permissionLevel']) ? str_replace('site', '', Cast::string($site['permissionLevel'])) : null,
            ));

        return new NodeOptionsPage($options);
    }
}
