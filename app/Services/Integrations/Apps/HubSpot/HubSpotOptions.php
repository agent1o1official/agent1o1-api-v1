<?php

declare(strict_types=1);

namespace App\Services\Integrations\Apps\HubSpot;

use App\Services\Integrations\Nodes\Cast;
use App\Services\Integrations\Options\HttpOptionsSource;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * The account's owners, and the deal and ticket pipelines with their stages. HubSpot
 * takes the private app token as a bearer token and can't search, so a search
 * filters what came back. A stage list follows the pipeline picked, else shows every
 * stage as "Pipeline: Stage".
 */
class HubSpotOptions extends HttpOptionsSource
{
    private const string API = 'https://api.hubapi.com/crm/v3';

    public function sources(): array
    {
        return ['hubspot.owners', 'hubspot.deal_pipelines', 'hubspot.deal_stages', 'hubspot.ticket_pipelines', 'hubspot.ticket_stages'];
    }

    protected function appName(): string
    {
        return 'HubSpot';
    }

    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        if ($source === 'hubspot.owners') {
            $body = $this->getJson($query, self::API.'/owners', ['limit' => 100, 'after' => $query->cursor]);
            $owners = collect(Cast::rows($body['results'] ?? []))->filter(fn (array $owner): bool => isset($owner['id']))
                ->map(fn (array $owner): array => ['id' => Cast::string($owner['id']), 'name' => trim(Cast::string($owner['firstName'] ?? '').' '.Cast::string($owner['lastName'] ?? '')) ?: Cast::string($owner['email'] ?? $owner['id']), 'email' => $owner['email'] ?? null])
                ->filter(fn (array $owner): bool => $query->matches($owner['name'], Cast::string($owner['email'])));

            return new NodeOptionsPage(
                $owners->map(fn (array $owner): NodeOption => new NodeOption($owner['id'], $owner['name'], $owner['email'])),
                data_get($body, 'paging.next.after') !== null ? Cast::string(data_get($body, 'paging.next.after')) : null,
            );
        }

        $object = str_starts_with($source, 'hubspot.ticket') ? 'tickets' : 'deals';
        $pipelines = collect(Cast::rows($this->getJson($query, self::API."/pipelines/{$object}")['results'] ?? []))->filter(fn (array $pipeline): bool => isset($pipeline['id']));

        if (str_ends_with($source, '_pipelines')) {
            return new NodeOptionsPage($pipelines->filter(fn (array $pipeline): bool => $query->matches(Cast::string($pipeline['label'] ?? '')))->map(fn (array $pipeline): NodeOption => new NodeOption(Cast::string($pipeline['id']), Cast::string($pipeline['label'] ?? $pipeline['id']))));
        }

        $chosen = trim(Cast::string($query->configString('pipeline_id')));
        $single = $chosen !== '' && $pipelines->contains(fn (array $pipeline): bool => Cast::string($pipeline['id']) === $chosen);

        return new NodeOptionsPage($this->stages($single ? $pipelines->filter(fn (array $pipeline): bool => Cast::string($pipeline['id']) === $chosen)->values()->all() : $pipelines->values()->all(), $query, ! $single));
    }

    /**
     * Get the stages of the pipelines, named with their pipeline when there are several.
     *
     * @param  array<int, array<string, mixed>>  $pipelines
     *
     * @return list<NodeOption>
     */
    private function stages(array $pipelines, NodeOptionsQuery $query, bool $prefix): array
    {
        $options = [];

        foreach ($pipelines as $pipeline) {
            foreach (Cast::rows($pipeline['stages'] ?? []) as $stage) {
                if (isset($stage['id']) && $query->matches(Cast::string($stage['label'] ?? ''))) {
                    $name = ($prefix ? Cast::string($pipeline['label'] ?? $pipeline['id']).': ' : '').Cast::string($stage['label'] ?? $stage['id']);
                    $options[] = new NodeOption(Cast::string($stage['id']), $name);
                }
            }
        }

        return $options;
    }
}
