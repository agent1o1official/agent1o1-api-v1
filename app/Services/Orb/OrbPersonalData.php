<?php

declare(strict_types=1);

namespace App\Services\Orb;

use App\Contracts\Auth\PersonalDataSource;
use App\Models\Auth\User;
use App\Models\Orb\Message;
use App\Models\Orb\Task;
use App\Models\Orb\Thread;

/** A person's chats and tasks with Orb. */
final class OrbPersonalData implements PersonalDataSource
{
    /** Get it. */
    public function personalData(User $user): array
    {
        return [
            'content/orb_chats' => Thread::query()->where('user_id', $user->id)->get()->map(fn (Thread $thread): array => [
                'workspace_id' => $thread->workspace_id,
                'kind' => $thread->kind->value,
                'title' => $thread->title,
                'messages' => $thread->messages()->oldest()->get()->map(fn (Message $message): array => ['role' => $message->role->value, 'content' => $message->content, 'created_at' => $message->created_at])->all(),
            ])->all(),
            'content/orb_tasks' => Task::query()->where('user_id', $user->id)->get()->map(fn (Task $task): array => ['workspace_id' => $task->workspace_id, 'title' => $task->title, 'instructions' => $task->instructions, 'status' => $task->status->value, 'created_at' => $task->created_at])->all(),
        ];
    }
}
