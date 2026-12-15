<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Actions\Notifications\SendNotification;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Agents\AgentConversation;
use App\Models\Runs\Run;
use App\Notifications\Runs\RunFailed;
use App\Services\Agents\AgentHost;

/** Tell owners, admins and the trigger's owner that a triggered agent run failed; in a chat the person sees it themselves. */
final readonly class NotifyAgentRunFailed
{
    public function __construct(private SendNotification $sendNotification) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;

        if ($turn->status !== TurnStatus::Failed || $turn->run_id === null || $turn->session->host !== AgentHost::KEY) {
            return;
        }

        $run = Run::query()->with(['workspace', 'triggeredBy'])->find($turn->run_id);
        $agent = AgentConversation::query()->with('agent')->find($turn->session->host_id)?->agent;

        if (! $run instanceof Run || $agent === null || $run->parent_run_id !== null) {
            return;
        }

        $this->sendNotification->handle(
            [...$run->workspace->ownersAndAdmins(), $run->triggeredBy],
            new RunFailed($run, "\"{$agent->name}\" couldn't finish its work", $agent->id, $turn->error),
        );
    }
}
