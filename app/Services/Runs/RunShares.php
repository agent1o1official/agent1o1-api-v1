<?php

declare(strict_types=1);

namespace App\Services\Runs;

use App\Enums\Billing\Feature;
use App\Models\Runs\Run;
use App\Models\Runs\RunShare;
use Illuminate\Database\Eloquent\Builder;

/** Decide what a run's public link may be and find the link a token opens. */
final readonly class RunShares
{
    public const int TOKEN_LENGTH = 40;

    /**
     * The expiry choices offered, in days.
     *
     * @var list<int>
     */
    public const array EXPIRY_DAYS = [1, 7, 30, 90];

    /** Determine whether a link can show the run: a top-level workflow run or agent reply. */
    public function canShare(Run $run): bool
    {
        return $run->parent_run_id === null && in_array($run->runnable_type, [Run::WORKFLOW_RUNNABLE, Run::AGENT_RUNNABLE], true);
    }

    /** Determine whether the run's plan may hide the badge. */
    public function canRemoveBranding(Run $run): bool
    {
        return (bool) $run->workspace->currentPlan()?->hasFeature(Feature::RemoveBranding);
    }

    /** Find the link a token opens, or null for one that is unknown, revoked or expired, or whose workspace is suspended or deleted. */
    public function findActive(string $token): ?RunShare
    {
        if (strlen($token) !== self::TOKEN_LENGTH || ! ctype_alnum($token)) {
            return null;
        }

        return RunShare::query()->active()->where('token', $token)
            ->whereHas('run.workspace', fn (Builder $workspaces): Builder => $workspaces->whereNull('suspended_at'))
            ->with('run.workspace')
            ->first();
    }
}
