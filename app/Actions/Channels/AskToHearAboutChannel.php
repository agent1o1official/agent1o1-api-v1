<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Auth\User;
use App\Models\Channels\ChannelInterest;
use App\Models\Workspaces\Workspace;

/** Remember that a member wants to hear when a channel opens. */
final readonly class AskToHearAboutChannel
{
    /** Ask for the member; someone already told once is told again. */
    public function handle(Workspace $workspace, User $user, ChannelKind $kind): ChannelInterest
    {
        return ChannelInterest::query()->updateOrCreate(['kind' => $kind->value, 'workspace_id' => $workspace->id, 'user_id' => $user->id], ['notified_at' => null]);
    }
}
