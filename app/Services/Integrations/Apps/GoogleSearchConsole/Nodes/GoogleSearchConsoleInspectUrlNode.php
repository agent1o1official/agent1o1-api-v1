<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSearchConsole\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Field;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_search_console_inspect_url', category: 'google_search_console')]
class GoogleSearchConsoleInspectUrlNode extends AbstractGoogleSearchConsoleNode
{
    public function name(): string
    {
        return 'Google Search Console: Inspect URL';
    }

    public function description(): string
    {
        return 'Tells whether Google has indexed a page, and when it was last crawled.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['site_url', 'inspection_url'],
            'properties' => [
                ...$this->credentialFields(),
                'site_url' => $this->siteField(),
                'inspection_url' => Field::text('Page URL', 'A full URL on the site above.', 'https://example.com/blog/post'),
            ],
        ];
    }

    protected function baseUrl(): string
    {
        return 'https://searchconsole.googleapis.com/v1';
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->post($context, '/urlInspection/index:inspect', $config, [
            'inspectionUrl' => $config['inspection_url'],
            'siteUrl' => $config['site_url'],
        ]);

        $index = (array) (data_get($response, 'inspectionResult.indexStatusResult') ?? []);

        return [
            'verdict' => $index['verdict'] ?? null,
            'coverage' => $index['coverageState'] ?? null,
            'indexing_state' => $index['indexingState'] ?? null,
            'robots_txt_state' => $index['robotsTxtState'] ?? null,
            'last_crawl_time' => $index['lastCrawlTime'] ?? null,
            'google_canonical' => $index['googleCanonical'] ?? null,
            'user_canonical' => $index['userCanonical'] ?? null,
            'crawled_as' => $index['crawledAs'] ?? null,
            'report_url' => data_get($response, 'inspectionResult.inspectionResultLink'),
        ];
    }
}
