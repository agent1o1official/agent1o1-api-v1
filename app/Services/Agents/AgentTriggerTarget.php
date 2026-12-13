<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Contracts\Triggers\TriggerTarget;
use App\Enums\Agents\ConversationSource;
use App\Enums\Runs\RunStatus;
use App\Exceptions\Triggers\TriggerTargetMissing;
use App\Models\Agents\Agent;
use App\Models\Runs\Run;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Let triggers start agents: each event opens a conversation on the published version, told what happened, and is recorded as a run that settles when the agent answers.
 */
final readonly class AgentTriggerTarget implements TriggerTarget
{
    public function __construct(
        private StartAgentConversation $start,
        private SendAgentMessage $send,
    ) {}

    /** Get the target type. */
    public function type(): string
    {
        return AgentHost::KEY;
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

    /** Determine whether the agent can run: it is there and published. */
    public function canRun(Trigger $trigger): bool
    {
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
    public function start(Trigger $trigger, array $payload): string
    {
        $agent = $this->agent($trigger) ?? throw new TriggerTargetMissing($trigger->id);
        $conversation = $this->start->handle($agent, $trigger->actingUser(), ConversationSource::Trigger, title: "{$trigger->type->value} trigger");

        $run = Run::query()->create([
            'workspace_id' => $agent->workspace_id,
            'runnable_type' => $conversation->getMorphClass(),
            'runnable_id' => $conversation->id,
            'status' => RunStatus::Running,
            'trigger_type' => $trigger->type->value,
            'input' => $payload === [] ? null : $payload,
            'triggered_by' => $trigger->actingUser()?->id,
            'started_at' => now(),
            'agent_context' => ['agent_id' => $agent->id],
        ]);

        $instruction = is_string($trigger->config['prompt'] ?? null) && $trigger->config['prompt'] !== '' ? $trigger->config['prompt'] : 'Something you watch for happened. Handle it.';

        try {
            $this->send->handle($conversation, "{$instruction}\n\nEvent:\n".json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $run->id);
        } catch (Throwable $e) {
            $run->update(['status' => RunStatus::Failed, 'error' => $e->getMessage(), 'finished_at' => now()]);

            throw $e;
        }

        return $run->id;
    }

    /**
     * Get the extra setting an agent trigger has: what to tell the agent.
     *
     * @return array<string, mixed>
     */
    public function configRules(): array
    {
        return ['config.prompt' => ['nullable', 'string', 'max:5000']];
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
