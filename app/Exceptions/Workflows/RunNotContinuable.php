<?php

declare(strict_types=1);

namespace App\Exceptions\Workflows;

use App\Exceptions\ApiException;

/** Thrown when a run can't be continued or retried as asked. */
final class RunNotContinuable extends ApiException
{
    /** Describe a run that has already finished. */
    public static function finished(): self
    {
        return new self('This run has already finished.');
    }

    /** Describe a run with no step stopped at a breakpoint. */
    public static function notPaused(): self
    {
        return new self('This run is not stopped at a breakpoint.');
    }

    /** Describe a run still going. */
    public static function stillRunning(): self
    {
        return new self('This run is still going. Wait for it to finish, or cancel it, before retrying.');
    }

    /** Describe a run that isn't a workflow's. */
    public static function notRetryable(): self
    {
        return new self('Only a workflow run can be retried.');
    }

    /** Describe a run that is one item of a loop, which only makes sense inside its parent. */
    public static function loopItem(): self
    {
        return new self('This run is one item of a loop. Retry the loop\'s run instead.');
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
