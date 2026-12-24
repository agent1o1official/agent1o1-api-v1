<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\PendingChannelInstall;
use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Keep the platform app installs waiting for Slack or Discord to send the member back, each under a state that works once.
 *
 * Anyone can be sent an install link, so the state alone proves nothing: the member who started must also finish it, signed in.
 */
final class ChannelInstalls
{
    private const int MINUTES = 10;

    /** Remember an install someone started, and get its state. */
    public function start(ChannelKind $kind, Workspace $workspace, User $user, ?string $returnTo): string
    {
        $state = Str::random(64);

        Cache::put($this->key($state), [
            'kind' => $kind->value,
            'workspace_id' => $workspace->id,
            'user_id' => $user->id,
            'return_to' => $returnTo ?? "/{$workspace->id}/settings/channels",
        ], now()->addMinutes(self::MINUTES));

        return $state;
    }

    /** Get the install behind a state, leaving it to be finished. */
    public function find(string $state): ?PendingChannelInstall
    {
        return $this->pending(Cache::get($this->key($state)));
    }

    /** Use up a state and get its install. */
    public function claim(string $state): ?PendingChannelInstall
    {
        $pending = $this->pending(Cache::pull($this->key($state)));

        // Pulling reads then deletes, so the atomic add is what stops two requests both using the state.
        return $pending instanceof PendingChannelInstall && Cache::add($this->key($state).':used', true, now()->addMinutes(self::MINUTES)) ? $pending : null;
    }

    /** Read a stored install. */
    private function pending(mixed $stored): ?PendingChannelInstall
    {
        $kind = is_array($stored) ? ChannelKind::tryFrom(Cast::string($stored['kind'] ?? null)) : null;

        return is_array($stored) && $kind instanceof ChannelKind
            ? new PendingChannelInstall($kind, Cast::string($stored['workspace_id'] ?? null), Cast::string($stored['user_id'] ?? null), Cast::string($stored['return_to'] ?? null))
            : null;
    }

    /** Get the cache key an install is kept under. */
    private function key(string $state): string
    {
        return 'channel-install:'.hash('sha256', $state);
    }
}
