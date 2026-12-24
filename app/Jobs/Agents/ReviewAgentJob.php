<?php

declare(strict_types=1);

namespace App\Jobs\Agents;

use App\Models\Agents\Agent;
use App\Services\Agents\Reflection\ReflectionReviews;
use App\Services\Ai\Calls\FailureMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Review one agent's recent conversations on the long-running queue. */
#[Timeout(300)]
#[Tries(1)]
final class ReviewAgentJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $agentId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Review it. */
    public function handle(ReflectionReviews $reviews): void
    {
        $agent = Agent::query()->with('workspace')->find($this->agentId);

        if ($agent instanceof Agent) {
            $reviews->run($agent);
        }
    }

    /** Fail the review the job left running. */
    public function failed(?Throwable $exception): void
    {
        resolve(ReflectionReviews::class)->failRunning($this->agentId, $exception instanceof Throwable ? FailureMessage::for($exception) : 'The review stopped before it finished.');
    }
}
