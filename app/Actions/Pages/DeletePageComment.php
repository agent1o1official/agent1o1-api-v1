<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Events\Pages\PageActivity;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;

/** Delete a comment, or a thread with its replies. */
final readonly class DeletePageComment
{
    /** Delete it. */
    public function handle(Page $page, PageComment $comment): void
    {
        $thread = $comment->parent_id ?? $comment->id;
        $comment->delete();
        event(new PageActivity($page, 'comments', ['thread_id' => $thread]));
    }
}
