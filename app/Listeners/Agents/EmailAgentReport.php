<?php

declare(strict_types=1);

namespace App\Listeners\Agents;

use App\Actions\Notifications\SendNotification;
use App\Enums\Runtime\TurnStatus;
use App\Events\Runtime\TurnFinished;
use App\Models\Agents\AgentConversation;
use App\Models\Runs\Run;
use App\Models\Runtime\Message;
use App\Notifications\Agents\AgentReport;
use App\Services\Agents\AgentHost;
use App\Services\Integrations\Nodes\Cast;

/** When a triggered agent run finishes and its trigger asks for it, email the reply to the members it names; those who left the workspace are skipped. */
final readonly class EmailAgentReport
{
    public function __construct(private SendNotification $sendNotification) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;

        if ($turn->run_id === null || $turn->status !== TurnStatus::Completed || $turn->loadMissing('session')->session->host !== AgentHost::KEY) {
            return;
        }

        $report = Cast::array(Run::query()->find($turn->run_id)->agent_context['email_report'] ?? []);
        $conversation = $report === [] ? null : AgentConversation::query()->with(['agent', 'workspace'])->find($turn->session->host_id);
        $text = Cast::string(Message::query()->whereKey($turn->reply_message_id)->value('content'));

        if (! $conversation instanceof AgentConversation || trim($text) === '') {
            return;
        }

        $people = $conversation->workspace->users()->whereKey(Cast::strings(is_array($report['recipients'] ?? null) ? $report['recipients'] : []))->get();
        $subject = Cast::string($report['subject'] ?? '');
        $this->sendNotification->handle($people, new AgentReport($conversation, $text, $turn->id, $subject === '' ? null : $subject, ($report['attach_pdf'] ?? false) === true));
    }
}
