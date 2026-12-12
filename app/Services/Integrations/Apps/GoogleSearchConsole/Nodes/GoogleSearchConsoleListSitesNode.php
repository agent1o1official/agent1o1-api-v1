<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\GoogleSearchConsole\Nodes;

use App\Data\Integrations\NodeContext;
use App\Enums\Integrations\ActionEffect;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Registry\AsNode;

#[AsNode(type: 'google_search_console_list_sites', category: 'google_search_console')]
class GoogleSearchConsoleListSitesNode extends AbstractGoogleSearchConsoleNode
{
    public function name(): string
    {
        return 'Google Search Console: List Sites';
    }

    public function description(): string
    {
        return 'Lists the sites the account can see, and its permission level on each.';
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
            ],
        ];
    }

    public function execute(NodeContext $context, array $config): array
    {
        $response = $this->get($context, '/sites', $config);

        return ['sites' => array_map(fn (array $site): array => [
            'site_url' => $site['siteUrl'] ?? null,
            'permission_level' => $site['permissionLevel'] ?? null,
        ], Cast::rows($response['siteEntry'] ?? []))];
    }
}
