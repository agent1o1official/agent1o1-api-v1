<?php

declare(strict_types=1);

namespace App\Services\Integrations\Credentials;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Find the connected account a step uses: the one it names, or the default.
 *
 * The default is the person's own personal account, else the workspace's;
 * among several, the one marked default, or the only one.
 */
final readonly class CredentialResolver
{
    /**
     * Find the account a step should use for an app.
     *
     * @throws ConnectorFailed
     */
    public function resolve(string $connectorKey, string $workspaceId, ?string $userId, ?string $credentialId = null): ConnectorCredential
    {
        $connector = Connector::query()->where('key', $connectorKey)->first()
            ?? throw new ConnectorFailed("There is no app called [{$connectorKey}].");

        $usable = ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $workspaceId)
            ->where('connector_id', $connector->id)
            ->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
                ->when($userId !== null, fn (Builder $query): Builder => $query->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $userId))));

        if ($credentialId !== null && $credentialId !== '') {
            return $usable->find($credentialId) ?? throw new ConnectorFailed("That {$connector->name} account isn't connected in this workspace.");
        }

        $accounts = $usable->get();

        return $this->preferred($accounts->where('scope', ConnectorCredentialScope::Personal))
            ?? $this->preferred($accounts->where('scope', ConnectorCredentialScope::Team))
            ?? throw new ConnectorFailed("Connect a {$connector->name} account in Apps, or pick one for this step.");
    }

    /**
     * Pick the default account, or the only one.
     *
     * @param  Collection<int, ConnectorCredential>  $accounts
     */
    private function preferred(Collection $accounts): ?ConnectorCredential
    {
        return $accounts->firstWhere('is_default', true) ?? ($accounts->count() === 1 ? $accounts->first() : null);
    }
}
