<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Enums\Agents\ConversationSource;
use App\Events\Runtime\TurnFinished;
use App\Jobs\Agents\SettleAgentStepJob;
use App\Models\Agents\AgentConversation;
use App\Services\Agents\AgentHost;

/** Hand a finished agent turn back to the workflow step that asked for it. */
final readonly class SettleAgentStep
{
    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $session = $event->turn->loadMissing('session')->session;

        if ($session->host === AgentHost::KEY && AgentConversation::query()->whereKey($session->host_id)->where('source', ConversationSource::Workflow)->exists()) {
            dispatch(new SettleAgentStepJob($event->turn->id));
        }
    }
}
