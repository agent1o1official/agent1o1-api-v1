<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Contracts\Channels\PostsToPlaces;
use App\Contracts\Triggers\ChecksTargetConfig;
use App\Contracts\Triggers\TriggerTarget;
use App\Enums\Agents\AgentAutonomy;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\DeploymentStatus;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Triggers\TriggerTargetMissing;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentDeployment;
use App\Models\Channels\ChannelConversation;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Calls\FailureMessage;
use App\Services\Channels\ChannelManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Let triggers start agents: each event opens a conversation on the published version, told what happened, and is recorded as a run that settles when the agent answers.
 */
final readonly class AgentTriggerTarget implements ChecksTargetConfig, TriggerTarget
{
    public const string TYPE = AgentHost::KEY;

    public function __construct(
        private StartAgentConversation $start,
        private SendAgentMessage $send,
        private ChannelManager $channels,
    ) {}

    /** Get the target type. */
    public function type(): string
    {
        return self::TYPE;
    }

    /** Determine whether the workspace has the agent. */
    public function exists(Workspace $workspace, string $id): bool
    {
        return Agent::query()->where('workspace_id', $workspace->id)->whereKey($id)->exists();
    }

    /** Get the agent's name. */
    public function name(Trigger $trigger): ?string
    {
        return $this->agent($trigger)?->name;
    }

    /** Determine whether the agent can run: it is there and published; a follow-up needs only the conversation it carries on. */
    public function canRun(Trigger $trigger): bool
    {
        if (AgentFollowUps::of($trigger) !== null) {
            return $this->followedUp($trigger) instanceof AgentConversation;
        }

        return $this->agent($trigger)?->isPublished() ?? false;
    }

    /** Determine whether the agent has a triggered run that hasn't finished. */
    public function isAlreadyRunning(Trigger $trigger): bool
    {
        return $this->runs($trigger)->whereIn('status', RunStatus::inFlight())->exists();
    }

    /** Count the agent's triggered runs executing now. */
    public function activeRuns(Trigger $trigger): int
    {
        return $this->runs($trigger)->whereIn('status', [RunStatus::Pending, RunStatus::Running])->count();
    }

    /**
     * Open a conversation for the event and record its run.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws TriggerTargetMissing
     */
    public function start(Trigger $trigger, array $payload, ?string $eventId = null): string
    {
        $agent = $this->agent($trigger) ?? throw new TriggerTargetMissing($trigger->id);
        $followUp = AgentFollowUps::of($trigger);
        $conversation = $followUp === null ? $this->start->handle($agent, $trigger->actingUser(), ConversationSource::Trigger, title: "{$trigger->type->value} trigger") : ($this->followedUp($trigger) ?? throw new TriggerTargetMissing($trigger->id));

        if ($followUp === null) {
            $this->applyConversationSettings($trigger, $conversation);
            $this->postTo($trigger, $agent, $conversation);
        }

        $run = Run::query()->create([
            'workspace_id' => $agent->workspace_id,
            'runnable_type' => $conversation->getMorphClass(),
            'runnable_id' => $conversation->id,
            'status' => RunStatus::Running,
            'trigger_type' => $trigger->type->value,
            'input' => $payload === [] ? null : $payload,
            'triggered_by' => $trigger->actingUser()?->id,
            'started_at' => now(),
            'agent_context' => ['agent_id' => $agent->id, ...(is_array($trigger->config['email_report'] ?? null) ? ['email_report' => $trigger->config['email_report']] : [])],
        ]);

        $instruction = is_string($trigger->config['prompt'] ?? null) && $trigger->config['prompt'] !== '' ? $trigger->config['prompt'] : 'Something you watch for happened. Handle it.';

        try {
            $this->send->handle($conversation, $followUp === null ? "{$instruction}\n\nEvent:\n".json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : '[Scheduled follow-up] You set this yourself on '.substr($followUp['set_at'], 0, 10).". Do it now and report what you found or did:\n\n{$followUp['task']}", $run->id);
        } catch (Throwable $e) {
            $run->update(['status' => RunStatus::Failed, 'error' => FailureMessage::for($e), 'finished_at' => now()]);

            throw $e;
        }

        return $run->id;
    }

    /**
     * Get the extra settings an agent trigger has: what to tell the agent, how freely it acts, whether it only simulates, and where it reports.
     *
     * @return array<string, mixed>
     */
    public function configRules(): array
    {
        return [
            'config.prompt' => ['nullable', 'string', 'max:5000'],
            'config.autonomy' => ['nullable', Rule::enum(AgentAutonomy::class)],
            'config.test_mode' => ['nullable', 'boolean'],
            'config.follow_up' => ['prohibited'],
            'config.email_report' => ['sometimes', 'nullable', 'array:recipients,subject,attach_pdf'],
            'config.email_report.recipients' => ['required_with:config.email_report', 'array', 'min:1', 'max:20'],
            'config.email_report.recipients.*' => ['uuid', 'exists:users,id'],
            'config.email_report.subject' => ['nullable', 'string', 'max:200'],
            'config.email_report.attach_pdf' => ['nullable', 'boolean'],
            'config.post_to' => ['sometimes', 'nullable', 'array:deployment_id,place,place_name'],
            'config.post_to.deployment_id' => ['required_with:config.post_to', 'uuid', 'exists:agent_deployments,id'],
            'config.post_to.place' => ['required_with:config.post_to', 'string', 'max:128'],
            'config.post_to.place_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Refuse posting to a channel deployment that belongs to another agent.
     *
     * @param  array<array-key, mixed>  $config
     *
     * @return array<string, string>
     */
    public function configErrors(string $targetId, array $config): array
    {
        $deploymentId = is_array($config['post_to'] ?? null) ? ($config['post_to']['deployment_id'] ?? null) : null;

        if (! is_string($deploymentId) || AgentDeployment::query()->where('agent_id', $targetId)->whereKey($deploymentId)->exists()) {
            return [];
        }

        return ['config.post_to.deployment_id' => 'Pick one of this agent\'s own channels to post in.'];
    }

    /** Run the triggered conversation with the trigger's own autonomy and test mode, when it sets them. */
    private function applyConversationSettings(Trigger $trigger, AgentConversation $conversation): void
    {
        $autonomy = AgentAutonomy::tryFrom(is_string($trigger->config['autonomy'] ?? null) ? $trigger->config['autonomy'] : '');
        $testMode = $trigger->config['test_mode'] ?? null;

        if ($autonomy === null && ! is_bool($testMode)) {
            return;
        }

        $conversation->forceFill([
            ...($autonomy instanceof AgentAutonomy ? ['autonomy' => $autonomy] : []),
            ...(is_bool($testMode) ? ['test_mode' => $testMode] : []),
        ])->save();
    }

    /**
     * Point the conversation at a place on one of the agent's channels when the trigger asks, so its reply is posted there and replies to it carry on.
     *
     * When the deployment is gone, paused, over its credits or not the agent's, the agent answers in the app as any trigger does.
     */
    private function postTo(Trigger $trigger, Agent $agent, AgentConversation $conversation): void
    {
        $target = is_array($trigger->config['post_to'] ?? null) ? $trigger->config['post_to'] : [];
        $deployment = AgentDeployment::query()->with('channelAccount')->where('agent_id', $agent->id)->find($target['deployment_id'] ?? null);
        $place = is_string($target['place'] ?? null) ? $target['place'] : '';

        if (! $deployment instanceof AgentDeployment || $place === '' || $deployment->status !== DeploymentStatus::Active || $deployment->isOverLimit() || ! $deployment->channelAccount->isActive()) {
            return;
        }

        $driver = $this->channels->for($deployment->channelAccount->kind);

        if (! $driver instanceof PostsToPlaces) {
            return;
        }

        $start = $driver->startAt($deployment->channelAccount, $place);
        $channel = ChannelConversation::query()->firstOrCreate(
            ['account_id' => $deployment->channel_account_id, 'thread_key' => $start['thread_key']],
            ['workspace_id' => $agent->workspace_id, 'context' => $start['context'], 'destination' => AgentChannelDestination::KEY, 'destination_id' => $deployment->id],
        );
        $conversation->forceFill(['deployment_id' => $deployment->id, 'channel_conversation_id' => $channel->id])->save();
    }

    /** Find the conversation a follow-up carries on. */
    private function followedUp(Trigger $trigger): ?AgentConversation
    {
        return AgentConversation::query()->where('workspace_id', $trigger->workspace_id)->where('agent_id', $trigger->target_id)->find(AgentFollowUps::of($trigger)['conversation_id'] ?? null);
    }

    /** Find the trigger's agent in its own workspace. */
    private function agent(Trigger $trigger): ?Agent
    {
        return Agent::query()->where('workspace_id', $trigger->workspace_id)->find($trigger->target_id);
    }

    /**
     * Get the agent's triggered runs.
     *
     * @return Builder<Run>
     */
    private function runs(Trigger $trigger): Builder
    {
        return Run::query()->where('runnable_type', 'agent_conversation')->where('agent_context->agent_id', $trigger->target_id);
    }
}
