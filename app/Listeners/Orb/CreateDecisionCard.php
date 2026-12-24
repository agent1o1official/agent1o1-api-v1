<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Approvals\ApprovalSource;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Events\Approvals\ApprovalRequested;
use App\Models\Approvals\Approval;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Orb\Decisions\RuleOffers;
use App\Services\Orb\Delivery;
use App\Services\Orb\OrbHost;
use App\Services\Orb\Threads;

/**
 * Turn an action Orb is holding into a decision card: in the chat it came from, or in the main thread when a task's run asked, marking the task as needing the member.
 *
 * An action an agent holds becomes a card in the main thread of each person
 * who may decide it, so it reaches their phone and linked channels.
 */
final readonly class CreateDecisionCard
{
    public function __construct(
        private Threads $threads,
        private Delivery $delivery,
        private RuleOffers $offers,
    ) {}

    /** Handle the event. */
    public function handle(ApprovalRequested $event): void
    {
        $approval = $event->approval;
        $call = $approval->subject;
        $session = $call instanceof ToolCall ? Session::query()->find($call->session_id) : null;

        if (! $session instanceof Session) {
            return;
        }

        if ($session->host !== OrbHost::KEY) {
            $this->cardForApprovers($approval, $call);

            return;
        }

        $thread = Thread::query()->find($session->host_id);

        if (! $thread instanceof Thread) {
            return;
        }

        $task = $thread->kind === ThreadKind::Task ? Task::query()->where('thread_id', $thread->id)->first() : null;
        $task?->forceFill(['needs_input' => true])->save();
        $target = $task instanceof Task ? $this->threads->main($thread->workspace_id, $thread->user_id) : $thread;

        $message = $target->messages()->create([
            'role' => MessageRole::Orb,
            'kind' => MessageKind::Decision,
            'content' => $approval->title,
            'card' => [...$this->card($approval, $call, $task), 'rule_offer' => $this->offers->for($approval, $call, $thread->user_id)],
            'source' => 'orb',
        ]);
        $target->forceFill(['last_message_at' => now()])->save();

        $this->delivery->send($message);
    }

    /**
     * Put an action another assistant (an agent) holds in the main thread of each person who may decide it, so they can decide it from wherever Orb reaches them.
     */
    private function cardForApprovers(Approval $approval, ToolCall $call): void
    {
        if ($approval->source !== ApprovalSource::AgentAction || $approval->form !== null) {
            return;
        }

        $workspace = $approval->workspace;
        $people = $approval->approver_ids === null || $approval->approver_ids === []
            ? $workspace->ownersAndAdmins()
            : $workspace->users()->whereIn('users.id', $approval->approver_ids)->get();

        foreach ($people->filter(fn (User $user): bool => $approval->canBeDecidedBy($user)) as $user) {
            $thread = $this->threads->main($workspace->id, $user->id);
            $message = $thread->messages()->create([
                'role' => MessageRole::Orb,
                'kind' => MessageKind::Decision,
                'content' => $approval->title,
                'card' => $this->card($approval, $call, null),
                'source' => 'orb',
            ]);
            $thread->forceFill(['last_message_at' => now()])->save();

            $this->delivery->send($message);
        }
    }

    /**
     * Get the card: the action, where it goes, what it sends, every recipient, Orb's recommendation, and what the safety check found.
     *
     * @return array<string, mixed>
     */
    private function card(Approval $approval, ToolCall $call, ?Task $task): array
    {
        return [
            'approval_id' => $approval->id,
            'approval_source' => $approval->source->value,
            'status' => $approval->status->value,
            'action' => $call->tool,
            'effect' => $call->effect?->value,
            'title' => $approval->title,
            'summary' => $approval->summary,
            'destination' => $approval->destination,
            'recipients' => $approval->recipients ?? [],
            'content' => $approval->content_preview,
            'recommendation' => $approval->recommendation?->value,
            'recommendation_reason' => $approval->recommendation_reason,
            'safety' => $approval->safety_verdict,
            'task_id' => $task?->id,
            'task_title' => $task?->title,
        ];
    }
}
