<?php

declare(strict_types=1);

namespace App\Jobs\Workflows;

use App\Actions\Workflows\Builder\RunBuilderTurn;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/** Answer one builder message on the long-running queue; never retried, since its tools already edited the draft. */
#[Timeout(300)]
#[Tries(1)]
final class ProcessBuilderMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $sessionId,
        public string $userMessageId,
        public string $replyId,
    ) {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Run the turn. */
    public function handle(RunBuilderTurn $turn): void
    {
        $session = WorkflowBuilderSession::query()->find($this->sessionId);
        $userMessage = WorkflowBuilderMessage::query()->find($this->userMessageId);
        $reply = WorkflowBuilderMessage::query()->find($this->replyId);

        if ($session instanceof WorkflowBuilderSession && $userMessage instanceof WorkflowBuilderMessage && $reply instanceof WorkflowBuilderMessage) {
            $turn->handle($session, $userMessage, $reply);
        }
    }

    /** Fail a reply whose worker gave up on it. */
    public function failed(?Throwable $exception): void
    {
        $session = WorkflowBuilderSession::query()->find($this->sessionId);
        $reply = WorkflowBuilderMessage::query()->find($this->replyId);

        if ($session instanceof WorkflowBuilderSession && $reply instanceof WorkflowBuilderMessage && $reply->processing_status->isInFlight()) {
            resolve(RunBuilderTurn::class)->fail($session, $reply);
        }
    }
}
