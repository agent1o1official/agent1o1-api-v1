<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Contracts\Artifacts\FindsFileChats;
use App\Data\Artifacts\FileChat;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Finds the agent and conversation behind the files of a chat.
 *
 * A session's host id is its conversation, or for work an agent did for
 * another chat, the agent itself; that work belongs to the chat that asked.
 */
final readonly class AgentFileChats implements FindsFileChats
{
    /**
     * Get the agent and chat behind each session, by session id, leaving out sessions no agent answers.
     *
     * @param  list<string>  $sessionIds
     *
     * @return array<string, FileChat>
     */
    public function find(Workspace $workspace, User $viewer, array $sessionIds): array
    {
        if ($sessionIds === [] || ! $workspace->allows($viewer, Permission::AgentView)) {
            return [];
        }

        $sessions = Session::query()->where('workspace_id', $workspace->id)->where('host', AgentHost::KEY)->whereKey($sessionIds)->get();
        $conversations = AgentConversation::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('runtime_session_id', [...$sessions->modelKeys(), ...$sessions->pluck('parent_session_id')->filter()])
            ->with('agent')
            ->get()
            ->keyBy('runtime_session_id');
        $helpers = Agent::withTrashed()->where('workspace_id', $workspace->id)->whereKey($sessions->whereNotNull('parent_session_id')->pluck('host_id'))->get()->keyBy('id');
        $chats = [];

        foreach ($sessions as $session) {
            $conversation = $conversations->get($session->parent_session_id ?? $session->id);
            $agent = $session->parent_session_id === null ? $conversation?->agent : $helpers->get((string) $session->host_id);

            if ($agent === null) {
                continue;
            }

            $opens = $conversation !== null && ! $conversation->agent->trashed() && $this->canOpen($workspace, $viewer, $conversation);
            $chats[$session->id] = new FileChat(
                agentId: $agent->id,
                agentName: $agent->name,
                agentIcon: $agent->icon,
                agentColor: $agent->color,
                chatId: $opens ? $conversation->id : null,
                chatTitle: $opens ? $conversation->title : null,
            );
        }

        return $chats;
    }

    /** Get a query for the ids of the sessions an agent answers. */
    public function sessionsOf(Workspace $workspace, string $agentId): QueryBuilder
    {
        return Session::query()
            ->select('id')
            ->where('workspace_id', $workspace->id)
            ->where('host', AgentHost::KEY)
            ->where(fn (Builder $query): Builder => $query
                ->where('host_id', $agentId)
                ->orWhereIn('host_id', AgentConversation::query()->select('id')->where('agent_id', $agentId)))
            ->toBase();
    }

    /** Determine whether the viewer can open the conversation: their own, or any for those who manage agents. */
    private function canOpen(Workspace $workspace, User $viewer, AgentConversation $conversation): bool
    {
        return $workspace->allows($viewer, Permission::AgentManage)
            || ($conversation->user_id === $viewer->id && $workspace->allows($viewer, Permission::AgentChat));
    }
}
