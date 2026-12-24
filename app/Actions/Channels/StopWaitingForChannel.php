<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelInterest;
use App\Models\Workspaces\Workspace;

/** Forget that a member wanted to hear when a channel opens. */
final readonly class StopWaitingForChannel
{
    /** Stop waiting for the member; nothing happens when they never asked. */
    public function handle(Workspace $workspace, User $user, ChannelKind $kind): void
    {
        ChannelInterest::query()->where('kind', $kind->value)->where('workspace_id', $workspace->id)->where('user_id', $user->id)->delete();
    }
}
