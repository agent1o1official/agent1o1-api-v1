<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Exceptions\ApiException;

/** Thrown when a builder session's state refuses a change: a stale draft, a reply in progress, an archived session, or a workflow edited elsewhere. */
final class BuilderConflict extends ApiException
{
    /** The draft moved on since the caller read it. */
    public static function staleDraft(): self
    {
        return new self('The draft was changed since you last loaded it. Reload it and try again.');
    }

    /** A reply is still being written. */
    public static function replyInProgress(): self
    {
        return new self('The assistant is still replying to your last message.');
    }

    /** The workflow was edited outside the session. */
    public static function workflowChanged(): self
    {
        return new self('The workflow was edited outside this session since the session loaded it. Promote again with "overwrite": true to replace those edits with this draft.');
    }

    /** The session is archived. */
    public static function archived(): self
    {
        return new self('This session is archived and can no longer be edited.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
