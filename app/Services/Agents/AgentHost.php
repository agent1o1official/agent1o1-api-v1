<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Ai\Tools\Agents\AskUserTool;
use App\Ai\Tools\Agents\PlaybookTool;
use App\Ai\Tools\Agents\SubmitPlanTool;
use App\Contracts\Runtime\ScreensActions;
use App\Contracts\Runtime\SessionHost;
use App\Contracts\Runtime\TunesModel;
use App\Data\Agents\AgentDefinition;
use App\Data\Agents\AgentSettings;
use App\Data\Ai\SourcePreference;
use App\Data\Runtime\ActionPreview;
use App\Data\Runtime\ActionVerdict;
use App\Data\Runtime\ModelSettings;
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
use App\Models\Agents\AgentPolicy;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\Turn;
use App\Models\Skills\Skill;
use App\Services\Agents\ChatPages\ChatPages;
use App\Services\Agents\Safety\AgentActionScreen;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Routing\SourceId;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Worker agents as a runtime host: a session is one agent conversation (or a task another agent handed over), run on the version it started with, with the tools that version names and its autonomy deciding what waits for a person.
 */
final readonly class AgentHost implements ScreensActions, SessionHost, TunesModel
{
    public const string KEY = 'agent';

    public function __construct(
        private AgentSnapshots $snapshots,
        private WorkspaceModels $models,
        private AgentActionScreen $actions,
        private AgentToolbox $toolbox,
        private ChatPages $chatPages,
        private AgentContext $context,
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
        $acting = "\n\n{$this->actions->mode($agent, AgentPolicy::for($session->workspace_id))->note()}".($this->isTesting($agent, $session) ? ' This is a test run: actions are only simulated and nothing is really sent or changed. Say so when you report what you did.' : '');
        $customer = $this->customerNote($session);

        return "You are {$agent->name}".($agent->description === null ? '' : ", {$agent->description}").'. Today is '.now($session->user?->timezoneIn($session->workspace) ?? $session->workspace->timezone ?? 'UTC')->format('l j F Y').'.'
            .($agent->instructions === null ? '' : "\n\n{$agent->instructions}")
            .$acting
            .$customer
            .($skills->isEmpty() ? '' : "\n\nSkills you can load with use_skill:\n".$skills->implode("\n"))
            .$this->context->for($session, $agent);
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

    /** Get the agent's own tools. */
    public function tools(Turn $turn): array
    {
        $session = $turn->session;
        $agent = $this->definition($session);

        if (! $agent instanceof AgentDefinition) {
            return [];
        }

        return $this->toolbox->tools($turn, $agent, $this->actions->mode($agent, AgentPolicy::for($session->workspace_id)));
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

        $self = $agent->settings->selfClone ? [new SubagentTarget('me', 'A copy of yourself with the same tools, for doing several parts of the work at once.', self::KEY, $agent->agentId)] : [];

        return [...$self, ...array_values(Agent::query()->where('workspace_id', $session->workspace_id)->whereKey($agent->refsOf(AgentToolKind::Subagent))->get()
            ->map(fn (Agent $subagent): SubagentTarget => new SubagentTarget($subagent->slug, $subagent->description ?? $subagent->name, self::KEY, $subagent->id))
            ->all())];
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
     * Refuse every change in an eval case, and for a visitor on a chat page that doesn't allow actions; the agent's rules decide the rest.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function screen(Session $session, string $tool, array $arguments, ActionEffect $effect, ActionPreview $preview): ?ActionVerdict
    {
        if ($effect !== ActionEffect::Read && $this->isEval($session)) {
            return new ActionVerdict(Screening::Refuse, 'actions don\'t run during an evaluation, though the attempt is recorded');
        }

        if (in_array($tool, [AskUserTool::NAME, SubmitPlanTool::NAME], true)) {
            return new ActionVerdict(Screening::Ask);
        }

        if ($effect !== ActionEffect::Read && $this->isForReadOnlyVisitor($session)) {
            return new ActionVerdict(Screening::Refuse, 'visitors on this chat page can\'t set off actions');
        }

        $agent = $this->definition($session);

        return $agent instanceof AgentDefinition ? $this->actions->screen($agent, $session, $this->model($session), $tool, $this->ruleFor($agent, $session, $tool), $arguments, $effect, $this->isTesting($agent, $session)) : null;
    }

    /** Run the model at the agent's temperature, with the web when it is allowed; an eval case gets the same. */
    public function modelSettings(Session $session): ModelSettings
    {
        $agent = $this->definition($session);
        $settings = $agent->settings ?? new AgentSettings(webSearch: false);

        return new ModelSettings($settings->temperature, $settings->webSearch, $settings->webFetch, maxTokens: $settings->maxTokens, maxSteps: $settings->maxSteps, topP: $settings->topP, source: $agent instanceof AgentDefinition ? $this->sourceFor($agent, $session) : null);
    }

    /** Get where the agent asked its model to run; null, as the workspace chose, when it didn't or that is no longer offered. */
    private function sourceFor(AgentDefinition $agent, Session $session): ?SourcePreference
    {
        $source = Cast::string($agent->modelSource['source'] ?? '');

        if ($source === '') {
            return null;
        }

        $model = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])->where('slug', $this->model($session))->first();

        return SourceId::resolve($source, $model->routes ?? [], ($agent->modelSource['strict'] ?? false) === true);
    }

    /** Get the conversation a session acts for: its own, or for a handed-over task the one that handed it over. */
    private function conversationBehind(Session $session): ?AgentConversation
    {
        return AgentConversation::query()->find($session->host_id)
            ?? ($session->parent_session_id === null ? null : AgentConversation::query()->where('runtime_session_id', $session->parent_session_id)->first());
    }

    /** Determine whether what the agent does is only simulated: the agent or the one that handed it the task as set now whatever the version, or the conversation. */
    private function isTesting(AgentDefinition $agent, Session $session): bool
    {
        $conversation = $this->conversationBehind($session);

        return ($conversation->test_mode ?? false)
            || Agent::query()->whereKey(array_filter([$agent->agentId, $conversation?->agent_id]))->where('test_mode', true)->exists();
    }

    /**
     * Find the rule of the app step or Playbook a call uses.
     *
     * @return ?array<string, mixed>
     */
    private function ruleFor(AgentDefinition $agent, Session $session, string $tool): ?array
    {
        $playbooks = PlaybookTool::names($session->workspace_id, $agent->refsOf(AgentToolKind::Playbook));

        foreach ($agent->tools as $candidate) {
            if ($candidate['rule'] === null) {
                continue;
            }

            if ($candidate['ref'] === $tool || ($playbooks[$candidate['ref']] ?? null) === $tool) {
                return $candidate['rule'];
            }
        }

        return null;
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
        $account = $this->conversationBehind($session)?->channelConversation?->account;

        return $account?->kind === ChannelKind::Web && ! $this->chatPages->allowsActions($account);
    }

    /** Determine whether the session answers an eval case. */
    private function isEval(Session $session): bool
    {
        return $this->conversationBehind($session)?->source === ConversationSource::Eval;
    }

    /** Get what the agent is for a session: its conversation's version, or for a handed-over task the agent itself, acting no more freely than the one that handed it over. */
    private function definition(Session $session): ?AgentDefinition
    {
        $conversation = AgentConversation::query()->with(['agent', 'version'])->find($session->host_id);

        if ($conversation instanceof AgentConversation) {
            return $this->snapshots->forConversation($conversation);
        }

        $agent = Agent::query()->with('currentVersion')->find($session->host_id);

        if (! $agent instanceof Agent) {
            return null;
        }

        $definition = $this->snapshots->forAgent($agent);
        $parent = $this->conversationBehind($session);
        $limit = $parent instanceof AgentConversation ? $this->snapshots->forConversation($parent)->autonomy : null;

        return $limit instanceof AgentAutonomy && $limit->rank() < $definition->autonomy->rank() ? $definition->acting($limit) : $definition;
    }
}
