<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Ai\Tools\Agents\AskUserTool;
use App\Ai\Tools\Agents\CancelFollowUpTool;
use App\Ai\Tools\Agents\CreateSkillTool;
use App\Ai\Tools\Agents\HandOffTool;
use App\Ai\Tools\Agents\ListFollowUpsTool;
use App\Ai\Tools\Agents\PlaybookTool;
use App\Ai\Tools\Agents\ReadPastChatTool;
use App\Ai\Tools\Agents\ScheduleFollowUpTool;
use App\Ai\Tools\Agents\SearchPastChatsTool;
use App\Ai\Tools\Agents\SubmitPlanTool;
use App\Ai\Tools\Agents\UpdateInstructionsTool;
use App\Ai\Tools\Agents\UpdateSkillTool;
use App\Ai\Tools\Runtime\CheckPlaybookRunTool;
use App\Ai\Tools\Runtime\CreateFileTool;
use App\Ai\Tools\Runtime\ImportSkillsTool;
use App\Ai\Tools\Runtime\ReadKnowledgeTool;
use App\Ai\Tools\Runtime\SearchKnowledgeTool;
use App\Ai\Tools\Runtime\UseSkillTool;
use App\Data\Agents\AgentDefinition;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Agents\ConversationSource;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Knowledge\DocumentEmbedding;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Workflows\Workflow;
use Laravel\Ai\Contracts\Tool;

/** An agent's own tools for a turn: what its version names, and what its settings and the conversation allow. */
final readonly class AgentToolbox
{
    /**
     * Get the tools.
     *
     * @return list<Tool>
     */
    public function tools(Turn $turn, AgentDefinition $agent, AgentAutonomy $mode): array
    {
        $conversation = AgentConversation::query()->with(['agent.workspace', 'workspace', 'user', 'runtimeSession'])->find($turn->session->host_id);

        return [
            ...$this->named($turn, $agent, $conversation?->isReadByOthers() ?? false),
            ...($conversation instanceof AgentConversation ? $this->forConversation($conversation, $mode) : []),
            ...($conversation instanceof AgentConversation && $conversation->source !== ConversationSource::Eval ? $this->bySettings($turn, $conversation, $agent) : []),
        ];
    }

    /**
     * Get the knowledge, skill and Playbook tools the agent's version names.
     *
     * @return list<Tool>
     */
    private function named(Turn $turn, AgentDefinition $agent, bool $sharedChat): array
    {
        $session = $turn->session;
        $collections = $agent->refsOf(AgentToolKind::Knowledge);
        $ownFiles = DocumentEmbedding::ARTIFACT_COLLECTION_PREFIX.$agent->agentId;

        if (DocumentEmbedding::query()->shared()->where('workspace_id', $session->workspace_id)->where('collection', $ownFiles)->exists()) {
            $collections[] = $ownFiles;
        }

        $skills = $agent->refsOf(AgentToolKind::Skill);
        $tools = [
            ...($collections === [] ? [] : [new SearchKnowledgeTool($session, $collections, cites: true, sharedChat: $sharedChat), new ReadKnowledgeTool($session, $collections, cites: true, sharedChat: $sharedChat)]),
            ...($skills === [] ? [] : [new UseSkillTool($session, $skills)]),
        ];

        $playbooks = $agent->refsOf(AgentToolKind::Playbook);
        $names = PlaybookTool::names($session->workspace_id, $playbooks);

        foreach (Workflow::query()->with('workspace')->where('workspace_id', $session->workspace_id)->whereKey($playbooks)->whereNotNull('current_version_id')->get() as $workflow) {
            $tools[] = new PlaybookTool($workflow, $session, $names[$workflow->id]);
        }

        if ($playbooks !== []) {
            $tools[] = new CheckPlaybookRunTool($session, $playbooks);
        }

        return $tools;
    }

    /**
     * Get the abilities the agent's settings switch on: making files, coming back later, searching past chats, and, with a member, changing itself.
     *
     * @return list<Tool>
     */
    private function bySettings(Turn $turn, AgentConversation $conversation, AgentDefinition $agent): array
    {
        $settings = $agent->settings;
        $withMember = $conversation->source === ConversationSource::Test && $conversation->user instanceof User;
        $session = $conversation->runtimeSession;
        $skills = $agent->refsOf(AgentToolKind::Skill);
        $editsSkills = $settings->editSkills && $withMember && $conversation->workspace->allows($conversation->user, Permission::AgentSkillManage);
        $editsInstructions = $settings->editInstructions && $withMember && $conversation->workspace->allows($conversation->user, Permission::AgentManage);

        return array_values(array_filter([
            $settings->createFiles && $session instanceof Session ? new CreateFileTool($session, $turn) : null,
            ...($settings->followUps && $withMember ? [new ScheduleFollowUpTool($conversation), new ListFollowUpsTool($conversation), new CancelFollowUpTool($conversation)] : []),
            ...($settings->pastChats && $withMember && SearchPastChatsTool::earlier($conversation)->exists() ? [new SearchPastChatsTool($conversation), new ReadPastChatTool($conversation)] : []),
            $editsInstructions ? new UpdateInstructionsTool($conversation->agent) : null,
            ...($editsSkills ? [new CreateSkillTool($conversation->agent, $conversation->user), new ImportSkillsTool($conversation->workspace, $conversation->user), $skills === [] ? null : new UpdateSkillTool($conversation->agent, $skills)] : []),
        ]));
    }

    /**
     * Get the tools that need a conversation: asking the person, proposing a plan, and handing a customer to a person.
     *
     * @return list<Tool>
     */
    private function forConversation(AgentConversation $conversation, AgentAutonomy $mode): array
    {
        $isCustomer = $conversation->source === ConversationSource::Channel && $conversation->deployment_id !== null && $conversation->handed_off_at === null;

        return array_values(array_filter([
            $isCustomer ? new HandOffTool($conversation) : null,
            ($conversation->source === ConversationSource::Test && $conversation->user_id !== null) || ($conversation->source === ConversationSource::Channel && $conversation->channel_conversation_id !== null) ? new AskUserTool : null,
            $mode === AgentAutonomy::Plan && $conversation->source !== ConversationSource::Eval ? new SubmitPlanTool($conversation) : null,
        ]));
    }
}
