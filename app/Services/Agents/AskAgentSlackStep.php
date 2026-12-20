<?php

declare(strict_types=1);

namespace App\Services\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Actions\Agents\StartAgentConversation;
use App\Contracts\Channels\SlackStepHandler;
use App\Enums\Agents\ConversationSource;
use App\Enums\Agents\DeploymentStatus;
use App\Enums\Runs\RunStatus;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Channels\SlackStepRefused;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentDeployment;
use App\Models\Auth\User;
use App\Models\Channels\SlackWorkflowStep;
use App\Models\Runs\Run;
use App\Services\Ai\Calls\FailureMessage;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * The `ask_agent` step in Slack's Workflow Builder: ask an agent deployed on the Slack app a question and hand its answer to later steps.
 *
 * On an app with one agent that agent answers; otherwise the step names it.
 * It acts only for the person in its "Asked by" input, matched to a member
 * who may chat with agents, so a Slack workflow never borrows anyone's access.
 */
final readonly class AskAgentSlackStep implements SlackStepHandler
{
    public const string CALLBACK_ID = 'ask_agent';

    public const string TRIGGER_TYPE = 'slack_workflow';

    private const int MAX_ANSWER_CHARS = 9_000;

    public function __construct(
        private SlackDriver $slack,
        private StartAgentConversation $start,
        private SendAgentMessage $send,
    ) {}

    /** Get the step's callback id. */
    public function callbackId(): string
    {
        return self::CALLBACK_ID;
    }

    /** Ask the agent. */
    public function start(SlackWorkflowStep $step): void
    {
        $inputs = $step->inputs ?? [];
        $account = $step->account;
        $member = $this->slack->memberFor($account, Cast::string($inputs['asked_by'] ?? null));

        if (! $member instanceof User || ! $account->workspace->allows($member, Permission::AgentChat)) {
            throw new SlackStepRefused('The person in "Asked by" must be a member of the workspace who can chat with agents, with the same email in Slack.');
        }

        $question = trim(Cast::string($inputs['question'] ?? null));

        if ($question === '') {
            throw new SlackStepRefused('Write the question to ask the agent.');
        }

        $agent = $this->agent(Cast::string($inputs['agent'] ?? null), $step);

        $run = null;

        try {
            $conversation = $this->start->handle($agent, $member, ConversationSource::Workflow, title: 'Slack workflow step');
            $run = Run::query()->create([
                'workspace_id' => $agent->workspace_id,
                'runnable_type' => $conversation->getMorphClass(),
                'runnable_id' => $conversation->id,
                'status' => RunStatus::Running,
                'trigger_type' => self::TRIGGER_TYPE,
                'input' => ['question' => $question],
                'triggered_by' => $member->id,
                'started_at' => now(),
                'agent_context' => ['agent_id' => $agent->id],
            ]);
            $step->forceFill(['run_id' => $run->id])->save();
            $this->send->handle($conversation, $question, $run->id);
        } catch (Throwable $exception) {
            if ($run instanceof Run && ! $run->refresh()->status->isTerminal()) {
                $run->markFailed(FailureMessage::for($exception));
            }

            throw new SlackStepRefused(FailureMessage::for($exception), previous: $exception);
        }
    }

    /**
     * Hand Slack the agent's answer and a link to the conversation.
     *
     * @return array<string, string>
     */
    public function outputs(SlackWorkflowStep $step, Run $run): array
    {
        $agentId = Cast::string(Cast::array($run->agent_context)['agent_id'] ?? null);

        return [
            'answer' => Str::limit(Cast::string(Cast::array($run->output)['reply'] ?? null), self::MAX_ANSWER_CHARS),
            'conversation_link' => rtrim(config()->string('app.frontend_url'), '/')."/{$run->workspace_id}/agents/{$agentId}/conversations/{$run->runnable_id}",
        ];
    }

    /**
     * Find the agent the step asks: the only one on the app, or the one it names.
     *
     * @throws SlackStepRefused
     */
    private function agent(string $named, SlackWorkflowStep $step): Agent
    {
        /** @var Collection<int, Agent> $agents */
        $agents = AgentDeployment::query()->with('agent')->where('channel_account_id', $step->account_id)->where('status', DeploymentStatus::Active)->get()
            ->map(fn (AgentDeployment $deployment): Agent => $deployment->agent)->unique('id')->values();
        $named = trim($named);
        $agent = $named === '' && $agents->count() === 1
            ? $agents->first()
            : $agents->first(fn (Agent $agent): bool => $agent->id === $named || Str::lower($agent->name) === Str::lower($named));

        if (! $agent instanceof Agent) {
            throw new SlackStepRefused($agents->isEmpty() ? 'No agent is deployed on this Slack app. Deploy one to it first.' : 'Name one of the agents deployed on this Slack app: '.$agents->pluck('name')->implode(', ').'.');
        }

        return $agent;
    }
}
