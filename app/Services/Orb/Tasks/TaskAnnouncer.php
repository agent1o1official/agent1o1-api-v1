<?php

declare(strict_types=1);

namespace App\Services\Orb\Tasks;

use App\Enums\Notifications\NotificationType;
use App\Enums\Orb\MessageKind;
use App\Enums\Orb\MessageRole;
use App\Jobs\Orb\AnnounceTaskUpdateJob;
use App\Models\Auth\User;
use App\Models\Orb\Task;
use App\Notifications\Orb\OrbTaskReady;
use App\Services\Orb\Delivery;
use App\Services\Orb\Threads;
use Illuminate\Support\Str;

/**
 * Orb messages the member first: a task with something for them gets a task update in the main thread, held back while they are mid-conversation.
 *
 * A brief, a meeting brief or a follow-up reminder also sends a notice, so
 * it reaches the bell and email as the member chose.
 */
final readonly class TaskAnnouncer
{
    private const int MAX_CHARS = 12000;

    public function __construct(
        private Threads $threads,
        private Delivery $delivery,
    ) {}

    /** Post the update now; only a quiet task's, unless the member asked for that run, waits for a pause in the chat, up to a limit. */
    public function announce(Task $task, string $text, bool $failed = false, int $waits = 0, bool $asked = false): void
    {
        $main = $this->threads->main($task->workspace_id, $task->user_id);
        $pause = config()->integer('orb.chat_pause_minutes');
        $busy = $task->quiet && ! $asked && ($main->last_message_at?->gt(now()->subMinutes($pause)) ?? false);

        if ($busy && $waits < config()->integer('orb.max_announce_waits')) {
            dispatch(new AnnounceTaskUpdateJob($task->id, $text, $failed, $waits + 1))->delay(now()->addMinutes($pause));

            return;
        }

        $summary = $failed ? "\"{$task->title}\" couldn't finish: {$text}" : "{$task->title}:".(str_contains(trim($text), "\n") ? "\n\n" : ' ').Str::limit(trim($text), self::MAX_CHARS);

        $message = $main->messages()->create([
            'role' => MessageRole::Orb,
            'kind' => MessageKind::TaskUpdate,
            'content' => $summary,
            'card' => ['task_id' => $task->id, 'title' => $task->title, 'status' => $task->status->value, 'needs_input' => $task->needs_input, 'failed' => $failed],
            'source' => 'orb',
            'failed' => $failed,
        ]);
        $main->forceFill(['last_message_at' => now()])->save();

        $this->delivery->send($message);

        if (! $failed && OrbTaskReady::typeFor($task->preset) instanceof NotificationType) {
            User::query()->find($task->user_id)?->notify(new OrbTaskReady($task, $text, $message->id));
        }
    }
}
