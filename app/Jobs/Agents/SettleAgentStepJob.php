<?php

declare(strict_types=1);

namespace App\Jobs\Agents;

use App\Enums\Runs\NodeRunStatus;
use App\Models\Agents\AgentConversation;
use App\Models\Runs\NodeRun;
use App\Models\Runtime\Turn;
use App\Services\Agents\Nodes\AgentNode;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Workflows\Engine\WorkflowRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/**
 * Carry a workflow's Agent step on with the agent's reply once its turn is over.
 *
 * The turn can finish before the step has marked itself waiting, so a step
 * not found yet is looked for again a few times.
 */
final class SettleAgentStepJob implements ShouldQueue
{
    use Queueable;

    private const int ATTEMPTS = 6;

    private const int RETRY_SECONDS = 5;

    public function __construct(public string $turnId, public int $attempt = 1) {}

    /** Settle it. */
    public function handle(WorkflowRunner $runner): void
    {
        $nodeRun = NodeRun::query()->with('run')->where('status', NodeRunStatus::AwaitingCallback)->where('output->awaiting_turn_id', $this->turnId)->first();

        if (! $nodeRun instanceof NodeRun) {
            if ($this->attempt < self::ATTEMPTS) {
                dispatch(new self($this->turnId, $this->attempt + 1))->delay(now()->addSeconds(self::RETRY_SECONDS));
            }

            return;
        }

        $turn = Turn::query()->findOrFail($this->turnId);
        $conversation = AgentConversation::query()->findOrFail(Cast::string($nodeRun->output['conversation_id'] ?? ''));

        try {
            $output = AgentNode::outputFor($turn, $conversation);
        } catch (RuntimeException $e) {
            $runner->failCallback($nodeRun, $e->getMessage());

            return;
        }

        $runner->resolveCallback((string) $nodeRun->callback_token, $output);
    }
}
