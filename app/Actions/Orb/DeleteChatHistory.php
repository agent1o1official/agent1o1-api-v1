<?php

declare(strict_types=1);

namespace App\Actions\Orb;

use App\Models\Auth\User;
use App\Models\Orb\Thread;
use App\Models\Workspaces\Workspace;

/**
 * Delete a member's chats with Orb in a workspace: every thread, topic and task chat, with their messages and the conversations Orb kept of them.
 *
 * Tasks, rules and memory stay; a task gets a fresh chat the next time it runs.
 */
final readonly class DeleteChatHistory
{
    /**
     * Create a new action instance.
     */
    public function __construct(private DeleteThreads $delete) {}

    /** Delete them, getting how many chats went. */
    public function handle(Workspace $workspace, User $user): int
    {
        return $this->delete->handle(Thread::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id));
    }
}
