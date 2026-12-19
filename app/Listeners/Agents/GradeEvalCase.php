<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\Agents\ConversationSource;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Jobs\Agents\GradeEvalCaseJob;
use App\Models\Agents\AgentConversation;
use App\Services\Agents\AgentHost;

/** When an agent finishes answering an eval case, queue its grading. */
final readonly class GradeEvalCase
{
    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;
        $session = $turn->loadMissing('session')->session;

        if ($session->host !== AgentHost::KEY || $turn->status === TurnStatus::AwaitingApproval || ! AgentConversation::query()->whereKey($session->host_id)->where('source', ConversationSource::Eval)->exists()) {
            return;
        }

        dispatch(new GradeEvalCaseJob($turn->id));
    }
}
