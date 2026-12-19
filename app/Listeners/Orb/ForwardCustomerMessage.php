<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Orb\MessageRole;
use App\Events\Agents\CustomerWroteDuringHandoff;
use App\Models\Orb\Task;
use App\Services\Orb\Handoffs\Handoffs;
use App\Services\Orb\Tasks\TaskAnnouncer;

/** Bring a customer's message during a handoff into the owner's task, and tell them in the main chat. */
final readonly class ForwardCustomerMessage
{
    public function __construct(
        private Handoffs $handoffs,
        private TaskAnnouncer $announcer,
    ) {}

    /** Handle the event. */
    public function handle(CustomerWroteDuringHandoff $event): void
    {
        $conversation = $event->conversation->loadMissing('channelConversation.identity');
        $task = Task::query()->with('thread')->find($conversation->handoff_task_id);

        if (! $task instanceof Task) {
            return;
        }

        $customer = $this->handoffs->customerName($conversation);
        $this->handoffs->note($task, MessageRole::Orb, "{$customer}: {$event->text}");
        $task->forceFill(['needs_input' => true])->save();
        $this->announcer->announce($task, "{$customer} wrote: {$event->text}");
    }
}
