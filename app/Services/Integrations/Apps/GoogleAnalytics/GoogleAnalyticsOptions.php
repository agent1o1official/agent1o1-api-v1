<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleAnalytics;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * GA4 properties across the accounts the member can see. The value is the
 * numeric property ID the reports take.
 */
class GoogleAnalyticsOptions extends HttpOptionsSource
{
    private const string ACCOUNT_SUMMARIES_URL = 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries';

    public function sources(): array
    {
        return ['google_analytics.properties'];
    }

    protected function appName(): string
    {
        return 'Google Analytics';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        $body = $this->getJson($query, self::ACCOUNT_SUMMARIES_URL, ['pageSize' => 200, 'pageToken' => $query->cursor]);

        $options = collect(Cast::rows($body['accountSummaries'] ?? []))
            ->flatMap(fn (array $account) => collect(Cast::rows($account['propertySummaries'] ?? []))
                ->filter(fn (array $property): bool => isset($property['property']))
                ->filter(fn (array $property): bool => $query->matches(Cast::string($property['displayName'] ?? ''), Cast::string($account['displayName'] ?? '')))
                ->map(fn (array $property): NodeOption => new NodeOption(
                    Cast::string(preg_replace('#^properties/#', '', Cast::string($property['property']))),
                    $property['displayName'] ?? null,
                    $account['displayName'] ?? null,
                )));

        return new NodeOptionsPage($options, $body['nextPageToken'] ?? null);
    }
}
