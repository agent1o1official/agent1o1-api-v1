<?php

declare(strict_types=1);

namespace App\Services\Orb\Handoffs;

use App\Actions\Agents\HandOff;
use App\Actions\Agents\ReplyToCustomer;
use App\Actions\Orb\UpdateTask;
use App\Enums\Orb\MessageRole;
use App\Enums\Orb\TaskStatus;
use App\Exceptions\Orb\TaskChangeRefused;
use App\Models\Agents\AgentConversation;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;
use App\Services\Orb\Delivery;
use Illuminate\Support\Str;

/**
 * A customer an agent handed to its owner, as an Orb task: the owner answers the customer from the task, and hands the conversation back to the agent when done.
 */
final readonly class Handoffs
{
    public function __construct(
        private ReplyToCustomer $reply,
        private HandOff $handOff,
        private UpdateTask $update,
        private Delivery $delivery,
    ) {}

    /** Get the customer conversation a task is the handoff of. */
    public function conversationFor(Task $task): ?AgentConversation
    {
        return AgentConversation::query()->with(['channelConversation.account', 'channelConversation.identity', 'runtimeSession', 'agent'])->where('handoff_task_id', $task->id)->latest()->first();
    }

    /**
     * Send the owner's reply to the customer, noting it in the task's chat.
     *
     * @throws TaskChangeRefused
     */
    public function reply(Task $task, string $text): void
    {
        $conversation = $this->conversationFor($task) ?? throw new TaskChangeRefused('This task has no customer to answer.');

        if (! $conversation->isHandedOff()) {
            throw new TaskChangeRefused('The agent has this conversation again.');
        }

        $this->reply->asPerson($conversation, $text, 'handoff:'.Str::uuid7());
        $this->note($task, MessageRole::User, 'To '.$this->customerName($conversation).": {$text}");
        $task->forceFill(['needs_input' => false])->save();
    }

    /**
     * Give the conversation back to the agent and mark the task done.
     *
     * @throws TaskChangeRefused
     */
    public function handBack(Task $task): void
    {
        $conversation = $this->conversationFor($task) ?? throw new TaskChangeRefused('This task has no customer to hand back.');

        $this->handOff->handBack($conversation);
        $this->update->handle($task, ['status' => TaskStatus::Done], byMember: true);
        $this->note($task, MessageRole::Orb, "Handed back to {$conversation->agent->name}.");
    }

    /** Get what the customer is called. */
    public function customerName(AgentConversation $conversation): string
    {
        return $conversation->channelConversation->identity->display_name ?? 'the customer';
    }

    /** Post a line in the task's chat. */
    public function note(Task $task, MessageRole $role, string $text): void
    {
        $thread = $task->thread;

        if (! $thread instanceof Thread) {
            return;
        }

        $message = $thread->messages()->create(['role' => $role, 'content' => $text, 'source' => 'handoff']);
        $thread->forceFill(['last_message_at' => now()])->save();
        $this->delivery->send($message);
    }
}
