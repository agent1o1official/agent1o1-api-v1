<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\ThreadKind;
use App\Events\Approvals\ApprovalRequested;
use App\Models\Approvals\Approval;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Models\Runtime\Session;
use App\Models\Runtime\ToolCall;
use App\Services\Orb\Delivery;
use App\Services\Orb\OrbHost;
use App\Services\Orb\Threads;

/**
 * Turn an action Orb is holding into a decision card: in the chat it came from, or in the main thread when a task's run asked, marking the task as needing the member.
 */
final readonly class CreateDecisionCard
{
    public function __construct(
        private Threads $threads,
        private Delivery $delivery,
    ) {}

    /** Handle the event. */
    public function handle(ApprovalRequested $event): void
    {
        $approval = $event->approval;
        $call = $approval->subject;
        $session = $call instanceof ToolCall ? Session::query()->find($call->session_id) : null;

        if (! $session instanceof Session || $session->host !== OrbHost::KEY) {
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
            'card' => $this->card($approval, $call, $task),
            'source' => 'orb',
        ]);
        $target->forceFill(['last_message_at' => now()])->save();

        $this->delivery->send($message);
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
