<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Actions\Orb\CreateTask;
use App\Data\Orb\NewTask;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\TaskOrigin;
use App\Enums\Runtime\MessageRole as RuntimeRole;
use App\Enums\Workspaces\Permission;
use App\Events\Agents\HandedOff;
use App\Models\Auth\User;
use App\Models\Runtime\Message;
use App\Services\Orb\Handoffs\Handoffs;
use App\Services\Orb\Tasks\TaskAnnouncer;
use Illuminate\Support\Str;

/** Turn a handoff into a task for the agent's owner: who wrote, what they want, the latest of the conversation, and a note in the owner's main chat. */
final readonly class CreateHandoffTask
{
    private const int RECENT_MESSAGES = 10;

    public function __construct(
        private CreateTask $create,
        private Handoffs $handoffs,
        private TaskAnnouncer $announcer,
    ) {}

    /** Handle the event. */
    public function handle(HandedOff $event): void
    {
        $conversation = $event->conversation->loadMissing(['deployment.creator', 'agent', 'workspace.owner', 'channelConversation.account', 'channelConversation.identity']);
        $workspace = $conversation->workspace;
        $creator = $conversation->deployment?->creator;
        $owner = $creator instanceof User && ($workspace->roleOf($creator)?->has(Permission::AssistantUse) ?? false) ? $creator : $workspace->owner;

        if (! $owner instanceof User) {
            return;
        }

        $customer = $this->handoffs->customerName($conversation);
        $channel = $conversation->channelConversation?->account->kind->label() ?? 'a channel';

        $task = $this->create->handle(new NewTask(
            user: $owner,
            workspace: $workspace,
            title: Str::limit("{$customer} needs you ({$conversation->agent->name})", 250),
            instructions: "{$conversation->agent->name} handed over {$customer} on {$channel}.\nReason: {$event->reason}\nSummary: {$event->summary}\nAnswer them with reply_to_customer when asked, and say when the owner might hand the conversation back.",
            origin: TaskOrigin::Handoff,
            needsInput: true,
        ));
        $conversation->forceFill(['handoff_task_id' => $task->id])->save();

        $recent = Message::query()->where('session_id', $conversation->runtime_session_id)->whereIn('role', [RuntimeRole::User, RuntimeRole::Assistant])->latest()->latest('id')->limit(self::RECENT_MESSAGES)->get()->reverse()
            ->map(fn (Message $message): string => ($message->role === RuntimeRole::User ? $customer : $conversation->agent->name).': '.Str::limit($message->content, 500))->implode("\n");

        $this->handoffs->note($task, MessageRole::Orb, "{$conversation->agent->name} handed over {$customer} on {$channel}.\nWhy: {$event->reason}\nWhat they want: {$event->summary}\n\nLatest:\n{$recent}");
        $this->announcer->announce($task, "{$customer} on {$channel} needs you: {$event->reason}");
    }
}
