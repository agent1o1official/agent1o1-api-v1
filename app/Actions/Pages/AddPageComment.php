<?php

declare(strict_types=1);

namespace App\Actions\Pages;

use App\Events\Pages\PageActivity;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;

/** Start a comment thread about a page or one of its blocks, or reply in one; a reply sits on its thread's block. */
final readonly class AddPageComment
{
    /** Add it. */
    public function handle(Page $page, User $author, string $body, ?PageComment $parent = null, ?string $blockId = null): PageComment
    {
        $comment = $page->comments()->create([
            'parent_id' => $parent?->id,
            'block_id' => $parent instanceof PageComment ? $parent->block_id : $blockId,
            'user_id' => $author->id,
            'body' => trim($body),
        ]);
        event(new PageActivity($page, 'comments', ['thread_id' => $parent->id ?? $comment->id]));

        return $comment;
    }
}
