<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/**
 * Delete a member's chats with Orb in a workspace: every thread, topic and task chat, with their messages and the conversations Orb kept of them.
 *
 * Tasks, rules and memory stay; a task gets a fresh chat the next time it runs.
 */
final readonly class DeleteChatHistory
{
    /** Delete them, getting how many chats went. */
    public function handle(Workspace $workspace, User $user): int
    {
        return DB::transaction(function () use ($workspace, $user): int {
            $threads = Thread::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id);
            Session::query()->whereIn('id', (clone $threads)->whereNotNull('runtime_session_id')->select('runtime_session_id'))->delete();

            return Cast::int($threads->delete());
        });
    }
}
