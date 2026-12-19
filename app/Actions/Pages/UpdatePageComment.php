<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Events\Pages\PageActivity;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;

/** Change a comment's text, or resolve or reopen its thread. */
final readonly class UpdatePageComment
{
    /** Change it. */
    public function handle(Page $page, PageComment $comment, User $user, ?string $body = null, ?bool $resolved = null): PageComment
    {
        if ($body !== null) {
            $comment->body = trim($body);
        }

        if ($resolved !== null) {
            $comment->forceFill($resolved ? ['resolved_at' => now(), 'resolved_by' => $user->id] : ['resolved_at' => null, 'resolved_by' => null]);
        }

        $comment->save();
        event(new PageActivity($page, 'comments', ['thread_id' => $comment->parent_id ?? $comment->id]));

        return $comment;
    }
}
