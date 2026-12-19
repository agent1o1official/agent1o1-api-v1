<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\Agents\ConversationSource;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Jobs\Agents\ScoreConversationJob;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentScoringSettings;
use App\Services\Agents\AgentHost;

/** When an agent with scoring on answers, score the conversation unless it goes on within the next minute. */
final readonly class ScoreQuietConversation
{
    private const int QUIET_SECONDS = 60;

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $session = $turn->loadMissing('session')->session;
        $conversation = $session->host === AgentHost::KEY && $turn->status === TurnStatus::Completed ? AgentConversation::query()->where('source', '!=', ConversationSource::Eval)->find($session->host_id) : null;

        if ($conversation instanceof AgentConversation && AgentScoringSettings::query()->where('agent_id', $conversation->agent_id)->where('enabled', true)->exists()) {
            dispatch(new ScoreConversationJob($conversation->id, $turn->id))->delay(now()->addSeconds(self::QUIET_SECONDS));
        }
    }
}
