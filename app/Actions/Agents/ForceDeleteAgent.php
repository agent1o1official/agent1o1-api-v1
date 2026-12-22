<?php

declare(strict_types=1);

namespace App\Actions\Agents;

use App\Actions\Approvals\CloseApprovals;
use App\Actions\Channels\DisconnectChannelAccount;
use App\Enums\Approvals\ApprovalStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Approvals\Approval;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Runtime\Memory;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Models\Triggers\Trigger;
use App\Services\Agents\AgentHost;
use App\Services\Agents\AgentTriggerTarget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Delete an agent for good with all it said and remembers: its conversations and their messages, memory, triggers and places on channels, with its chat page. */
final readonly class ForceDeleteAgent
{
    public function __construct(
        private CloseApprovals $approvals,
        private DeployAgent $deploy,
        private DisconnectChannelAccount $disconnect,
    ) {}

    /** Delete it. */
    public function handle(Agent $agent): void
    {
        $sessions = fn (): Builder => Session::query()->where('workspace_id', $agent->workspace_id)->where('host', AgentHost::KEY)
            ->where(fn (Builder $query): Builder => $query->where('host_id', $agent->id)->orWhereIn('host_id', AgentConversation::query()->where('agent_id', $agent->id)->pluck('id')));
        $calls = ToolCall::query()->whereIn('session_id', $sessions()->select('id'))->whereNotNull('approval_id')->select('approval_id');

        $pages = DB::transaction(function () use ($agent, $sessions, $calls): array {
            $pages = [];

            foreach (AgentDeployment::query()->with('channelAccount.workspace')->where('agent_id', $agent->id)->get() as $deployment) {
                $account = $deployment->channelAccount;
                $this->deploy->remove($deployment);

                if ($account->kind === ChannelKind::Web) {
                    $pages[] = $account;
                }
            }

            $this->approvals->handle(Approval::query()->whereIn('id', $calls), ApprovalStatus::Withdrawn, 'The agent was deleted.');
            Trigger::query()->where('workspace_id', $agent->workspace_id)->where('target_type', AgentTriggerTarget::TYPE)->where('target_id', $agent->id)->get()->each->delete();
            Memory::query()->where('workspace_id', $agent->workspace_id)->where('scope', "agent:{$agent->id}")->delete();
            DocumentEmbedding::query()->where('workspace_id', $agent->workspace_id)->where('collection', DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.$agent->id)->delete();
            $sessions()->delete();
            $agent->forceDelete();

            return $pages;
        });

        array_map($this->disconnect->handle(...), $pages);
    }
}
