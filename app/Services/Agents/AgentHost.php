<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Ai\Tools\Agents\HandOffTool;
use App\Ai\Tools\Agents\PlaybookTool;
use App\Ai\Tools\Runtime\ReadKnowledgeTool;
use App\Ai\Tools\Runtime\SearchKnowledgeTool;
use App\Ai\Tools\Runtime\UseSkillTool;
use App\Contracts\Runtime\ScreensActions;
use App\Contracts\Runtime\SessionHost;
use App\Data\Agents\AgentDefinition;
use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Data\Runtime\NodeBinding;
use App\Data\Runtime\SubagentTarget;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Agents\ConversationSource;
use App\Enums\Approvals\ApprovalSource;
use App\Enums\Channels\ChannelKind;
use App\Enums\Integrations\ActionEffect;
use App\Enums\Runtime\Screening;
use App\Enums\Workspaces\Permission;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use App\Models\Workflows\Workflow;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Agents\Trust\AgentTrust;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Ai\Catalog\WorkspaceModels;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * Worker agents as a runtime host: a session is one agent conversation (or a task another agent handed over), run on the version it started with, with the tools that version names and its autonomy deciding what waits for a person.
 */
final readonly class AgentHost implements ScreensActions, SessionHost
{
    public const string KEY = 'agent';

    public function __construct(
        private AgentSnapshots $snapshots,
        private WorkspaceModels $models,
        private AgentTrust $trust,
        private ChatPages $chatPages,
    ) {}

    /** Get the key sessions name this host by. */
    public function key(): string
    {
        return self::KEY;
    }

    /** Get the agent's instructions, with its skills named. */
    public function instructions(Session $session): string
    {
        $agent = $this->definition($session);

        if (! $agent instanceof AgentDefinition) {
            return 'This agent no longer exists. Say so briefly.';
        }

        $skills = Skill::query()->whereKey($agent->refsOf(AgentToolKind::Skill))->where('workspace_id', $session->workspace_id)->orderBy('name')->get(['slug', 'name', 'description'])
            ->map(fn (Skill $skill): string => "- {$skill->slug}: {$skill->name}".($skill->description === null ? '' : " ({$skill->description})"));
        $readOnly = $agent->autonomy === AgentAutonomy::ReadOnly ? "\nYou are read-only: you can look things up but never change anything." : '';
        $customer = $this->customerNote($session);

        return "You are {$agent->name}".($agent->description === null ? '' : ", {$agent->description}").'. Today is '.now($session->workspace->timezone ?? 'UTC')->format('l j F Y').'.'
            .($agent->instructions === null ? '' : "\n\n{$agent->instructions}")
            .$readOnly
            .$customer
            .($skills->isEmpty() ? '' : "\n\nSkills you can load with use_skill:\n".$skills->implode("\n"));
    }

    /** Get the agent's own model, else the workspace's default, else the platform's. */
    public function model(Session $session): string
    {
        return $this->modelFor($session->workspace_id, $this->definition($session)?->modelCatalogId);
    }

    /** Get the catalogue model an agent runs on: its own, else the workspace's default, else the platform's. */
    public function modelFor(string $workspaceId, ?string $modelCatalogId): string
    {
        $model = $modelCatalogId === null ? null : ModelCatalog::query()->whereKey($modelCatalogId)->value('slug');

        return is_string($model) ? $model : ($this->models->default($workspaceId)->slug ?? config()->string('agents.model_catalog'));
    }

    /** Get the knowledge, skill and Playbook tools the agent's version names, and for a customer conversation the handoff to a person. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $agent = $this->definition($session);

        if (! $agent instanceof AgentDefinition) {
            return [];
        }

        $tools = [];
        $collections = $agent->refsOf(AgentToolKind::Knowledge);
        $skills = $agent->refsOf(AgentToolKind::Skill);

        if ($collections !== []) {
            $tools[] = new SearchKnowledgeTool($session, $collections);
            $tools[] = new ReadKnowledgeTool($session, $collections);
        }

        if ($skills !== []) {
            $tools[] = new UseSkillTool($session, $skills);
        }

        $customer = AgentConversation::query()->where('source', ConversationSource::Channel)->whereNotNull('deployment_id')->whereNull('handed_off_at')->find($session->host_id);

        if ($customer instanceof AgentConversation) {
            $tools[] = new HandOffTool($customer);
        }

        $playbooks = Workflow::query()->where('workspace_id', $session->workspace_id)->whereKey($agent->refsOf(AgentToolKind::Playbook))->whereNotNull('current_version_id')->get();

        foreach ($playbooks as $workflow) {
            $tools[] = new PlaybookTool($workflow, $session);
        }

        return $tools;
    }

    /** Get the live channel of the conversation. */
    public function channels(Session $session): array
    {
        return [new PrivateChannel("agent-sessions.{$session->id}")];
    }

    /** Let the member it is with follow it, and anyone who manages agents. */
    public function canAccess(User $user, Session $session): bool
    {
        $role = $session->workspace->roleOf($user);

        return $role !== null && ($role->has(Permission::AgentManage) || ($session->user_id === $user->id && $role->has(Permission::AgentChat)));
    }

    /** Share one memory across the agent's conversations; an eval case neither reads nor changes it. */
    public function memoryScope(Session $session): ?string
    {
        $agent = $this->definition($session);

        return $agent instanceof AgentDefinition && ! $this->isEval($session) ? "agent:{$agent->agentId}" : null;
    }

    /** Get what waits for a person, from the agent's autonomy. */
    public function approvalThreshold(Session $session): ActionEffect
    {
        return ($this->definition($session)->autonomy ?? AgentAutonomy::Ask)->threshold();
    }

    /** Record approvals as the agent's. */
    public function approvalSource(): ApprovalSource
    {
        return ApprovalSource::AgentAction;
    }

    /** Get the app steps the agent's version names, with their fixed settings. */
    public function nodeBindings(Session $session): array
    {
        return array_map(
            fn (array $tool): NodeBinding => new NodeBinding($tool['ref'], $tool['config'] ?? [], $tool['exposed_fields']),
            $this->definition($session)?->toolsOf(AgentToolKind::Node) ?? [],
        );
    }

    /** Get the agents this one may hand tasks to; a task's own session hands out none. */
    public function subagents(Session $session): array
    {
        $agent = $this->definition($session);

        if (! $agent instanceof AgentDefinition || ! AgentConversation::query()->whereKey($session->host_id)->exists()) {
            return [];
        }

        return array_values(Agent::query()->where('workspace_id', $session->workspace_id)->whereKey($agent->refsOf(AgentToolKind::Subagent))->get()
            ->map(fn (Agent $subagent): SubagentTarget => new SubagentTarget($subagent->slug, $subagent->description ?? $subagent->name, self::KEY, $subagent->id))
            ->all());
    }

    /** Agents get no cloud computer yet. */
    public function usesSandbox(Session $session): bool
    {
        return false;
    }

    /** Get the label an agent's charges carry. */
    public function chargeReason(): string
    {
        return 'Agent';
    }

    /**
     * Refuse every change for a read-only agent, in an eval case, and for a visitor on a chat page that doesn't allow actions; let a tool a person trusted run without asking.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        if ($effect === ActionEffect::Read) {
            return null;
        }

        if ($this->isEval($session)) {
            return new ActionVerdict(Screening::Refuse, 'actions don\'t run during an evaluation, though the attempt is recorded');
        }

        $agent = $this->definition($session);

        if ($agent?->autonomy === AgentAutonomy::ReadOnly) {
            return new ActionVerdict(Screening::Refuse, 'this agent is read-only');
        }

        if ($this->isForReadOnlyVisitor($session)) {
            return new ActionVerdict(Screening::Refuse, 'visitors on this chat page can\'t set off actions');
        }

        return $agent instanceof AgentDefinition && $this->trust->allows($agent->agentId, $tool) ? new ActionVerdict(Screening::Allow, 'a person trusted this agent to run it without asking') : null;
    }

    /** Say who the agent is talking with when a customer reached it on a channel. */
    private function customerNote(Session $session): string
    {
        $conversation = AgentConversation::query()->with('channelConversation.account', 'channelConversation.identity')->where('source', ConversationSource::Channel)->find($session->host_id);
        $channel = $conversation?->channelConversation;

        if ($channel === null) {
            return '';
        }

        $name = $channel->identity->display_name ?? null;

        return "\nYou are talking with a customer".($name === null ? '' : " ({$name})")." on {$channel->account->kind->label()}. They are not a member of the workspace: share only what your instructions allow, and keep replies short enough for a chat.";
    }

    /** Determine whether the session answers a visitor whose chat page only lets the agent read. */
    private function isForReadOnlyVisitor(Session $session): bool
    {
        $account = AgentConversation::query()->with('channelConversation.account')->find($session->host_id)?->channelConversation?->account;

        return $account?->kind === ChannelKind::Web && ! $this->chatPages->allowsActions($account);
    }

    /** Determine whether the session answers an eval case. */
    private function isEval(Session $session): bool
    {
        return AgentConversation::query()->whereKey($session->host_id)->where('source', ConversationSource::Eval)->exists();
    }

    /** Get what the agent is for a session: its conversation's version, or for a handed-over task the agent itself. */
    private function definition(Session $session): ?AgentDefinition
    {
        $conversation = AgentConversation::query()->with(['agent', 'version'])->find($session->host_id);

        if ($conversation instanceof AgentConversation) {
            return $this->snapshots->forConversation($conversation);
        }

        $agent = Agent::query()->with('currentVersion')->find($session->host_id);

        return $agent instanceof Agent ? $this->snapshots->forAgent($agent) : null;
    }
}
