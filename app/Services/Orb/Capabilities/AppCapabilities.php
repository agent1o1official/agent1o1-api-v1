<?php

declare(strict_types=1);

namespace App\Services\Orb\Capabilities;

use App\Data\Orb\OrbApp;
use App\Data\Runtime\NodeBinding;
use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Integrations\Connector;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Runtime\Session;
use App\Services\Integrations\Registry\NodeRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The member's connected apps as Orb's actions: every step of each app they can use, pinned to one account, their own or the workspace's shared one, never someone else's.
 *
 * The model is never shown the account field, so it can't point a step at another account.
 */
final readonly class AppCapabilities
{
    public function __construct(private NodeRegistry $nodes) {}

    /**
     * Get the steps Orb may use, each pinned to its account.
     *
     * @return list<NodeBinding>
     */
    public function bindings(Session $session): array
    {
        $accounts = $this->accounts($session->workspace_id, $session->user_id);

        if ($accounts->isEmpty()) {
            return [];
        }

        $bindings = [];

        foreach ($this->nodes->descriptors() as $node) {
            $account = $accounts->get($node->category);

            if ($node->requiresConnector && $account instanceof ConnectorCredential) {
                $bindings[] = new NodeBinding($node->type, ['credential_id' => $account->id]);
            }
        }

        return $bindings;
    }

    /**
     * Get the names of the apps Orb can act in.
     *
     * @return list<string>
     */
    public function appNames(Session $session): array
    {
        return array_values($this->accounts($session->workspace_id, $session->user_id)->map(fn (ConnectorCredential $account): string => $account->connector->name)->sort()->all());
    }

    /**
     * Get every active app, each with the account Orb would use in it for the member.
     *
     * @return list<OrbApp>
     */
    public function apps(string $workspaceId, string $userId): array
    {
        $accounts = $this->accounts($workspaceId, $userId);

        return array_values(Connector::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Connector $connector): OrbApp => new OrbApp($connector, $accounts->get($connector->key)))
            ->all());
    }

    /**
     * Get the member's account for the first of some apps they have connected; their own only when asked.
     *
     * @param  list<string>  $apps
     */
    public function accountFor(string $workspaceId, string $userId, array $apps, bool $ownOnly = false): ?ConnectorCredential
    {
        $accounts = $this->accounts($workspaceId, $userId);

        foreach ($apps as $app) {
            $account = $accounts->get($app);

            if ($account instanceof ConnectorCredential && (! $ownOnly || $account->created_by === $userId)) {
                return $account;
            }
        }

        return null;
    }

    /**
     * Get the account Orb uses for each app, keyed by the app: the member's own default or newest, else the workspace's.
     *
     * @return Collection<string, ConnectorCredential>
     */
    private function accounts(string $workspaceId, ?string $userId): Collection
    {
        if ($userId === null) {
            return new Collection;
        }

        $usable = ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $workspaceId)
            ->where(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Team)
                ->orWhere(fn (Builder $query): Builder => $query->where('scope', ConnectorCredentialScope::Personal)->where('created_by', $userId)))
            ->latest()
            ->get()
            ->filter(fn (ConnectorCredential $account): bool => $account->connector->is_active && (! $account->isExpired() || $account->canRefresh()));

        /** @var Collection<string, ConnectorCredential> */
        return $usable
            ->groupBy(fn (ConnectorCredential $account): string => $account->connector->key)
            ->map(fn (Collection $group): ?ConnectorCredential => $this->preferred($group->where('scope', ConnectorCredentialScope::Personal)) ?? $this->preferred($group->where('scope', ConnectorCredentialScope::Team)))
            ->filter()
            ->toBase();
    }

    /**
     * Pick the default account, else the newest.
     *
     * @param  Collection<int, ConnectorCredential>  $accounts
     */
    private function preferred(Collection $accounts): ?ConnectorCredential
    {
        return $accounts->firstWhere('is_default', true) ?? $accounts->first();
    }
}
