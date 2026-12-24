<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Orb\MessageKind;
use App\Events\Approvals\ApprovalResolved;
use App\Models\Orb\Message;
use App\Models\Orb\Task;
use App\Services\Orb\Delivery;

/** Show a decided card as decided, and let its task stop needing the member once no card of it waits. */
final readonly class UpdateDecisionCard
{
    public function __construct(private Delivery $delivery) {}

    /** Handle the event. */
    public function handle(ApprovalResolved $event): void
    {
        $approval = $event->approval;
        $cards = Message::query()->where('kind', MessageKind::Decision)->where('card->approval_id', $approval->id)->with('thread')->get();

        foreach ($cards as $card) {
            $card->card = [...$card->card ?? [], 'status' => $approval->status->value, 'decided_at' => $approval->decided_at?->toIso8601String()];
            $card->save();
            $this->delivery->update($card);

            $taskId = $card->card['task_id'] ?? null;

            if (is_string($taskId) && ! Message::query()->where('kind', MessageKind::Decision)->where('card->task_id', $taskId)->where('card->status', 'pending')->exists()) {
                Task::query()->whereKey($taskId)->update(['needs_input' => false]);
            }
        }
    }
}
