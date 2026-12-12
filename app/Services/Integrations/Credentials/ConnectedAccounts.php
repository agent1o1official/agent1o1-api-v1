<?php

declare(strict_types=1);

namespace App\Services\Integrations\Credentials;

use App\Enums\Integrations\ConnectorCredentialScope;
use App\Models\Auth\User;
use App\Models\Integrations\ConnectorCredential;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/** Find the connected accounts of an app a member can use: the team's and their own. */
final class ConnectedAccounts
{
    /**
     * Pick an account for an app: the one asked for, else the member's own, the default and the newest first.
     *
     * @throws ValidationException
     */
    public function pick(Workspace $workspace, User $user, string $connector, ?string $credentialId): ConnectorCredential
    {
        $accounts = $this->usable($workspace, $user, $connector);
        $chosen = $credentialId !== null ? $accounts->firstWhere('id', $credentialId) : $accounts->first();

        return $chosen ?? throw ValidationException::withMessages(['credential_id' => 'Connect this app in Apps first.']);
    }

    /**
     * List the working accounts for an app, best first.
     *
     * @return Collection<int, ConnectorCredential>
     */
    public function usable(Workspace $workspace, User $user, string $connector): Collection
    {
        return $this->visible($workspace, $user, $connector)
            ->filter(fn (ConnectorCredential $credential): bool => ! $credential->isExpired() || $credential->canRefresh())
            ->sortByDesc(fn (ConnectorCredential $credential): array => [$credential->scope === ConnectorCredentialScope::Personal, $credential->is_default, $credential->created_at?->getTimestamp() ?? 0])
            ->values();
    }

    /** Determine whether the member has an account for an app that needs reconnecting. */
    public function hasExpired(Workspace $workspace, User $user, string $connector): bool
    {
        return $this->visible($workspace, $user, $connector)->contains(fn (ConnectorCredential $credential): bool => $credential->isExpired() && ! $credential->canRefresh());
    }

    /**
     * Get the accounts for an app the member can see.
     *
     * @return Collection<int, ConnectorCredential>
     */
    private function visible(Workspace $workspace, User $user, string $connector): Collection
    {
        return ConnectorCredential::query()
            ->with('connector')
            ->where('workspace_id', $workspace->id)
            ->whereHas('connector', fn (Builder $query): Builder => $query->where('key', $connector))
            ->visibleTo($user)
            ->get();
    }
}
