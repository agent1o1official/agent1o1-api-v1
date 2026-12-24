<?php

declare(strict_types=1);

namespace App\Jobs\Agents;

use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Turn;
use App\Services\Agents\Evaluations\ConversationScorer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Score a conversation once it has gone quiet, retrying a passing model error; one that went on since is left for its next turn's job. */
#[Timeout(180)]
#[Tries(3)]
#[Backoff(30, 120)]
final class ScoreConversationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $conversationId, public string $turnId)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Score it. */
    public function handle(ConversationScorer $scorer): void
    {
        $conversation = AgentConversation::query()->find($this->conversationId);
        $latest = $conversation === null ? null : Turn::query()->where('session_id', $conversation->runtime_session_id)->latest()->latest('id')->value('id');

        if ($conversation === null || $latest !== $this->turnId) {
            return;
        }

        try {
            $scorer->score($conversation);
        } catch (InsufficientCredits) {
            return;
        }
    }
}
