<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Enums\Agents\ConversationSource;
use App\Exceptions\Agents\AgentNotPublished;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Services\Agents\AgentHost;
use Illuminate\Support\Facades\DB;

/** Start a conversation with an agent on its published version, or on its draft for a test, with the runtime session that answers it. */
final readonly class StartAgentConversation
{
    /**
     * Start it.
     *
     * @throws AgentNotPublished
     */
    public function handle(Agent $agent, ?User $user, ConversationSource $source, bool $onDraft = false, ?string $title = null): AgentConversation
    {
        if (! $onDraft && ! $agent->isPublished()) {
            throw new AgentNotPublished("{$agent->name} has no published version yet.");
        }

        return DB::transaction(function () use ($agent, $user, $source, $onDraft, $title): AgentConversation {
            $conversation = AgentConversation::query()->create([
                'workspace_id' => $agent->workspace_id,
                'agent_id' => $agent->id,
                'agent_version_id' => $onDraft ? null : $agent->current_version_id,
                'user_id' => $user?->id,
                'source' => $source,
                'title' => $title,
            ]);

            $session = Session::query()->create(['workspace_id' => $agent->workspace_id, 'user_id' => $user?->id, 'host' => AgentHost::KEY, 'host_id' => $conversation->id, 'title' => $title]);
            $conversation->forceFill(['runtime_session_id' => $session->id])->save();
            $conversation->setRelation('runtimeSession', $session);

            return $conversation;
        });
    }
}
