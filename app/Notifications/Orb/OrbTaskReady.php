<?php

declare(strict_types=1);

namespace App\Notifications\Orb;

use App\Enums\Notifications\NotificationType;
use App\Enums\Orb\TaskPreset;
use App\Models\Orb\Task;
use App\Notifications\AppNotification;
use Illuminate\Support\Str;
use Override;

/** Tell the member their brief, a meeting brief or a follow-up reminder is waiting in Orb. */
final class OrbTaskReady extends AppNotification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(Task $task, string $text, private readonly string $messageId)
    {
        parent::__construct(
            type: self::typeFor($task->preset) ?? NotificationType::OrbBriefReady,
            title: $task->title,
            body: Str::limit(Str::squish($text), 300),
            data: ['task_id' => $task->id, 'message_id' => $messageId],
            workspaceId: $task->workspace_id,
        );
    }

    /**
     * Get the kind of notice a task's preset sends, or null when it sends none.
     */
    public static function typeFor(?TaskPreset $preset): ?NotificationType
    {
        return match ($preset) {
            TaskPreset::Brief => NotificationType::OrbBriefReady,
            TaskPreset::MeetingPrep => NotificationType::OrbMeetingBriefReady,
            TaskPreset::FollowUp => NotificationType::OrbFollowUpDue,
            default => null,
        };
    }

    /** Get a key that sends each update once. */
    #[Override]
    public function idempotencyKey(): string
    {
        return "orb-task:{$this->messageId}";
    }
}
