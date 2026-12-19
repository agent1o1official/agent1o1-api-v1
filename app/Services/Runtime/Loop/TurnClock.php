<?php

declare(strict_types=1);

namespace App\Services\Runtime\Loop;

use Closure;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;

/** Stop a turn cleanly before a step it has no time or steps left for, so it can carry on in another job. */
final class TurnClock
{
    private bool $ranOut = false;

    private readonly float $startedAt;

    public function __construct(private readonly int $seconds)
    {
        $this->startedAt = microtime(true);
    }

    /** Let the step run, or stop the turn there; the first step always runs, so every stretch gets somewhere. */
    public function handle(PendingStep $step, Closure $next): mixed
    {
        if ($step->number > 0 && ($step->isFinalStep || microtime(true) - $this->startedAt >= $this->seconds)) {
            $this->ranOut = true;

            return StepResult::stop();
        }

        return $next($step);
    }

    /** Determine whether it stopped the turn. */
    public function ranOut(): bool
    {
        return $this->ranOut;
    }
}
