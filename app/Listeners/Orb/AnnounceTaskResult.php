<?php

declare(strict_types=1);

namespace App\Listeners\Orb;

use App\Enums\Runtime\TurnStatus;
use App\Enums\Triggers\TriggerType;
use App\Events\Runtime\TurnFinished;
use App\Models\Orb\Task;
use App\Models\Runs\Run;
use App\Models\Runtime\Message;
use App\Services\Orb\OrbHost;
use App\Services\Orb\Tasks\TaskAnnouncer;

/** When a task's run finishes, tell the member in the main thread, unless a quiet task found nothing that needs them. */
final readonly class AnnounceTaskResult
{
    public function __construct(private TaskAnnouncer $announcer) {}

    /** Handle the event. */
    public function handle(TurnFinished $event): void
    {
        $turn = $event->turn;

        if ($turn->run_id === null || ! in_array($turn->status, [TurnStatus::Completed, TurnStatus::Failed], true)) {
            return;
        }

        $session = $turn->loadMissing('session')->session;
        $task = $session->host === OrbHost::KEY ? Task::query()->where('thread_id', $session->host_id)->first() : null;

        if (! $task instanceof Task) {
            return;
        }

        $failed = $turn->status === TurnStatus::Failed;
        $text = $failed ? ($turn->error ?? 'Something went wrong.') : Message::query()->whereKey($turn->reply_message_id)->value('content');

        if (! is_string($text) || trim($text) === '' || OrbHost::isQuietReply($text)) {
            return;
        }

        $asked = Run::query()->whereKey($turn->run_id)->where('trigger_type', TriggerType::Manual)->exists();

        $this->announcer->announce($task, $text, $failed, asked: $asked);
    }
}
