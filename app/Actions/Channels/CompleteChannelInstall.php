<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Data\Channels\CompletedChannelInstall;
use App\Data\Channels\PendingChannelInstall;
use App\Enums\Channels\ChannelKind;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelInstalls;

/** Finish installing the platform Slack or Discord app, only for the signed-in member who started it. */
final readonly class CompleteChannelInstall
{
    public function __construct(
        private ChannelInstalls $installs,
        private InstallSlackApp $slack,
        private InstallDiscordApp $discord,
    ) {}

    /**
     * Use up the state, check who is finishing, and install the app.
     *
     * @throws ChannelConnectFailed
     */
    public function handle(User $user, string $state, string $code): CompletedChannelInstall
    {
        $pending = $this->installs->claim($state);

        if (! $pending instanceof PendingChannelInstall) {
            throw new ChannelConnectFailed('This install link has expired. Start again from the app.');
        }

        if ($pending->userId !== $user->id) {
            throw new ChannelConnectFailed('This install was started from a different account. Sign in as that account, or start again.');
        }

        $workspace = Workspace::query()->find($pending->workspaceId);

        if (! $workspace instanceof Workspace || $workspace->isSuspended() || ! $workspace->allows($user, Permission::ChannelManage)) {
            throw new ChannelConnectFailed("You can't connect channels in this workspace any more. Ask an admin.");
        }

        $account = match ($pending->kind) {
            ChannelKind::Slack => $this->slack->handle($workspace, $user, $code, route('hooks.channels.slack-oauth')),
            ChannelKind::Discord => $this->discord->handle($workspace, $user, $code, route('hooks.channels.discord-oauth')),
            default => throw new ChannelConnectFailed("{$pending->kind->label()} isn't installed this way."),
        };

        return new CompletedChannelInstall($account, $pending->returnPath('connected'));
    }
}
