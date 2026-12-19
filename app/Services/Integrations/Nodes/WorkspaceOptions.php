<?php

declare(strict_types=1);

namespace App\Services\Integrations\Nodes;

use App\Contracts\Integrations\OptionsSource;
use App\Models\Integrations\ConnectorCredential;
use App\Services\Auth\Timezones;
use App\Services\Integrations\Options\NodeOption;
use App\Services\Integrations\Options\NodeOptionsPage;
use App\Services\Integrations\Options\NodeOptionsQuery;

/**
 * Load the choices steps share across apps: the timezones a schedule or date can use and the accounts a request can sign in with.
 */
final readonly class WorkspaceOptions implements OptionsSource
{
    /**
     * Get the sources it loads.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return ['system.timezones', 'workspace.connector_credentials'];
    }

    /** Load one page of choices. */
    public function load(string $source, NodeOptionsQuery $query): NodeOptionsPage
    {
        return $source === 'system.timezones' ? $this->timezones($query) : $this->connectorCredentials($query);
    }

    /** Get the timezones, each with its offset now. */
    private function timezones(NodeOptionsQuery $query): NodeOptionsPage
    {
        $zones = array_filter(Timezones::options(), fn (array $zone): bool => $query->matches($zone['id'], $zone['label']));

        return new NodeOptionsPage(array_map(fn (array $zone): NodeOption => new NodeOption($zone['id'], $zone['label']), $zones));
    }

    /** Get the workspace's team accounts and the member's own personal ones, the same set any app step offers them. */
    private function connectorCredentials(NodeOptionsQuery $query): NodeOptionsPage
    {
        $credentials = ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $query->workspace->id)
            ->visibleTo($query->user)
            ->orderBy('name')
            ->get()
            ->filter(fn (ConnectorCredential $credential): bool => $query->matches($credential->name, (string) $credential->account_label));

        return new NodeOptionsPage($credentials->map(fn (ConnectorCredential $credential): NodeOption => new NodeOption(
            $credential->id,
            $credential->name,
            trim(($credential->connector->name ?? '').' '.($credential->account_label ?? '')) ?: null,
        ))->values());
    }
}
