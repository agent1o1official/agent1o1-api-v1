<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Auth\AuthEvent;
use App\Enums\Workspaces\Role;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Turn an audience into people, the same way for an in-app banner (one person at a time) and an email campaign (everyone at once).
 *
 * An audience may set plans (plan slugs a workspace is on), roles ("owners"
 * or "all"), workspace_ids, user_ids and inactive_days (no sign-in and no run
 * in their workspaces for that long); every key set must hold, and an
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

        $inactiveDays = $this->inactiveDays($audience);

        if ($inactiveDays !== null && ! $this->inactive(User::query()->whereKey($user->id), $inactiveDays)->exists()) {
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
     * Determine whether an audience limits nobody, so people who aren't signed in are in it too.
     *
     * @param  ?array<string, mixed>  $audience
     */
    public function isEveryone(?array $audience): bool
    {
        $audience ??= [];

        return $this->strings($audience['user_ids'] ?? []) === [] && $this->inactiveDays($audience) === null
            && $this->strings($audience['plans'] ?? []) === [] && $this->strings($audience['workspace_ids'] ?? []) === []
            && ($audience['roles'] ?? 'all') !== 'owners';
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
        $inactiveDays = $this->inactiveDays($audience);

        return User::query()->whereNull('suspended_at')
            ->when($inactiveDays !== null, fn (Builder $query): Builder => $this->inactive($query, (int) $inactiveDays))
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
     * Get the days without activity an audience asks for, or null.
     *
     * @param  array<string, mixed>  $audience
     */
    private function inactiveDays(array $audience): ?int
    {
        $days = $audience['inactive_days'] ?? null;

        return is_int($days) && $days > 0 ? $days : null;
    }

    /**
     * Keep the people who joined before the cutoff and haven't signed in or run anything since.
     *
     * @param  Builder<User>  $query
     *
     * @return Builder<User>
     */
    private function inactive(Builder $query, int $days): Builder
    {
        $cutoff = now()->subDays($days);

        return $query->where('users.created_at', '<', $cutoff)
            ->whereNotExists(fn (QueryBuilder $events): QueryBuilder => $events->selectRaw('1')->from('auth_events')->whereColumn('auth_events.user_id', 'users.id')->where('auth_events.event', AuthEvent::LoggedIn->value)->where('auth_events.created_at', '>=', $cutoff))
            ->whereDoesntHave('workspaces', fn (Builder $workspaces): Builder => $workspaces->whereExists(fn (QueryBuilder $runs): QueryBuilder => $runs->selectRaw('1')->from('runs')->whereColumn('runs.workspace_id', 'workspaces.id')->where('runs.created_at', '>=', $cutoff)));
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
