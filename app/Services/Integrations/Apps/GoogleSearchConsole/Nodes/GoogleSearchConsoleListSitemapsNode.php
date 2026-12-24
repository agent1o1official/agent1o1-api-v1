<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSearchConsole\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_search_console_list_sitemaps', category: 'google_search_console')]
class GoogleSearchConsoleListSitemapsNode extends AbstractGoogleSearchConsoleNode
{
    public function name(): string
    {
        return 'Google Search Console: List Sitemaps';
    }

    public function description(): string
    {
        return 'Lists a site\'s sitemaps, when they were last read and whether they have errors.';
    }

    public function effect(array $config): ActionEffect
    {
        return ActionEffect::Read;
    }

    public function configSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['site_url'],
            'properties' => [
                ...$this->credentialFields(),
                'site_url' => $this->siteField(),
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, $this->sitePath($config).'/sitemaps', $config);

        return ['sitemaps' => array_map(fn (array $sitemap): array => [
            'path' => $sitemap['path'] ?? null,
            'last_submitted' => $sitemap['lastSubmitted'] ?? null,
            'last_downloaded' => $sitemap['lastDownloaded'] ?? null,
            'is_pending' => (bool) ($sitemap['isPending'] ?? false),
            'errors' => Cast::int($sitemap['errors'] ?? 0),
            'warnings' => Cast::int($sitemap['warnings'] ?? 0),
        ], Cast::rows($response['sitemap'] ?? []))];
    }
}
