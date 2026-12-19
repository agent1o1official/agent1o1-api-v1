<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Message;

/** What a person said to agents, and what any assistant remembers about them. */
final class AgentPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'content/agent_conversations' => AgentConversation::query()->where('user_id', $user->id)->get()->map(fn (AgentConversation $conversation): array => [
                ...$conversation->only(['id', 'workspace_id', 'agent_id', 'title', 'created_at']),
                'messages' => Message::query()->where('session_id', $conversation->runtime_session_id)->oldest()->get()->map(fn (Message $message): array => ['role' => $message->role->value, 'content' => $message->content, 'created_at' => $message->created_at])->all(),
            ])->all(),
            'content/memories' => Memory::query()->where('user_id', $user->id)->get()->map(fn (Memory $memory): array => $memory->only(['workspace_id', 'key', 'value', 'type', 'updated_at']))->all(),
        ];
    }
}
