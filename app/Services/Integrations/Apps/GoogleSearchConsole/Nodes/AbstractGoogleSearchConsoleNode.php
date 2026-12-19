<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSearchConsole\Nodes;

use App\Contracts\Integrations\DeclaresEffect;
use App\Contracts\Integrations\Node;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Nodes\Concerns\CallsGoogleJsonApi;
use App\Services\Integrations\Nodes\Field;

/**
 * Shared request handling for the Google Search Console node family.
 */
abstract class AbstractGoogleSearchConsoleNode implements DeclaresEffect, Node
{
    use CallsGoogleJsonApi;

    protected function baseUrl(): string
    {
        return 'https://www.googleapis.com/webmasters/v3';
    }

    protected function appName(): string
    {
        return 'Google Search Console';
    }

    /**
     * @return array<string, mixed>
     */
    protected function siteField(): array
    {
        return Field::dynamic('Site', 'google_search_console.sites', 'Pick a site. A domain property looks like sc-domain:example.com.', 'https://example.com/');
    }

    /**
     * `/sites/{siteUrl}` with the URL encoded: it contains `:` and `/`.
     *
     * @param  array<string, mixed>  $config
     */
    protected function sitePath(array $config): string
    {
        return '/sites/'.rawurlencode(Cast::string($config['site_url']));
    }
}
