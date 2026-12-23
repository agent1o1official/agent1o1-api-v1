<?php

declare(strict_types=1);

namespace App\Contracts\Artifacts;

use App\Data\Artifacts\FileChat;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Query\Builder;

/** Tells which agent and chat files came from, by the runtime session kept on them. */
interface FindsFileChats
{
    /**
     * Get the agent and chat behind each session, by session id, leaving out sessions no agent answers.
     *
     * @param  list<string>  $sessionIds
     *
     * @return array<string, FileChat>
     */
    public function find(Workspace $workspace, User $viewer, array $sessionIds): array;

    /** Get a query for the ids of the sessions an agent answers. */
    public function sessionsOf(Workspace $workspace, string $agentId): Builder;
}
