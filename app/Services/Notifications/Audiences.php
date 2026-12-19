<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turn an audience into people, the same way for an in-app banner (one person at a time) and an email campaign (everyone at once).
 *
 * An audience may set plans (plan slugs a workspace is on), roles ("owners"
 * or "all"), workspace_ids and user_ids; every key set must hold, and an
 * empty audience is everyone.
 */
final readonly class Audiences
{
    /**
     * Determine whether a person is in an audience.
     *
     * @param  ?array<string, mixed>  $audience
     */
    public function matches(User $user, ?array $audience): bool
    {
        $audience ??= [];
        $userIds = $this->strings($audience['user_ids'] ?? []);

        if ($userIds !== [] && ! in_array($user->id, $userIds, true)) {
            return false;
        }

        $workspaceIds = $this->workspaceIds($audience);

        if ($workspaceIds === null) {
            return true;
        }

        return $user->workspaces()->whereIn('workspaces.id', $workspaceIds)
            ->when(($audience['roles'] ?? 'all') === 'owners', fn (Builder $query): Builder => $query->where('workspace_members.role', Role::Owner->value))
            ->exists();
    }

    /**
     * Get everyone in an audience who isn't suspended.
     *
     * @param  ?array<string, mixed>  $audience
     *
     * @return Builder<User>
     */
    public function query(?array $audience): Builder
    {
        $audience ??= [];
        $userIds = $this->strings($audience['user_ids'] ?? []);
        $workspaceIds = $this->workspaceIds($audience);
        $owners = ($audience['roles'] ?? 'all') === 'owners';

        return User::query()->whereNull('suspended_at')
            ->when($userIds !== [], fn (Builder $query): Builder => $query->whereIn('id', $userIds))
            ->when($workspaceIds !== null, fn (Builder $query): Builder => $query->whereHas('workspaces', fn (Builder $inner): Builder => $inner->whereIn('workspaces.id', $workspaceIds ?? [])->when($owners, fn (Builder $role): Builder => $role->where('workspace_members.role', Role::Owner->value))));
    }

    /**
     * Get the workspaces an audience reaches through, or null when it isn't limited by workspace.
     *
     * @param  array<string, mixed>  $audience
     *
     * @return ?list<string>
     */
    private function workspaceIds(array $audience): ?array
    {
        $plans = $this->strings($audience['plans'] ?? []);
        $listed = $this->strings($audience['workspace_ids'] ?? []);

        if ($plans === [] && $listed === [] && ($audience['roles'] ?? 'all') !== 'owners') {
            return null;
        }

        $workspaces = Workspace::query()->when($listed !== [], fn (Builder $query): Builder => $query->whereIn('id', $listed));

        if ($plans === []) {
            return $this->strings($workspaces->pluck('id')->all());
        }

        $ids = [];

        foreach ($workspaces->cursor() as $workspace) {
            if (in_array($workspace->currentPlan()?->slug, $plans, true)) {
                $ids[] = $workspace->id;
            }
        }

        return $ids;
    }

    /**
     * Keep the strings of a list.
     *
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : [];
    }
}
