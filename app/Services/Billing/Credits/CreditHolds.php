<?php

declare(strict_types=1);

namespace App\Services\Billing\Credits;

use App\Models\Billing\CreditHold;
use App\Models\Workspaces\Workspace;
use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;

/**
 * Set credits aside while work is going on, so jobs running side by side can't all start on the same last credits.
 *
 * A hold is a typical charge, not a worst case. Work done inside other work shares its hold, and one left by a worker
 * that died runs out by itself.
 */
#[Singleton]
final class CreditHolds
{
    private int $own = 0;

    /**
     * Do the work with credits set aside for it.
     *
     * The check, when given, runs with the workspace locked, so two jobs can't both pass it before either has its hold.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @param  ?Closure(): void  $check
     *
     * @return TResult
     */
    public function during(Workspace $workspace, int $credits, Closure $work, ?Closure $check = null): mixed
    {
        if ($this->own > 0 || $credits <= 0) {
            return $work();
        }

        $hold = DB::transaction(function () use ($workspace, $credits, $check): CreditHold {
            if ($check instanceof Closure) {
                Workspace::query()->whereKey($workspace->id)->lockForUpdate()->value('id');
                $check();
            }

            return CreditHold::query()->create(['workspace_id' => $workspace->id, 'credits' => $credits, 'expires_at' => now()->addMinutes(config()->integer('billing.holds.expire_after_minutes'))]);
        });
        $this->own = $credits;

        try {
            return $work();
        } finally {
            $this->own = 0;
            rescue(fn () => $hold->delete());
        }
    }

    /** Get the credits set aside for the workspace's other work. */
    public function heldByOthers(Workspace $workspace): int
    {
        $held = (int) CreditHold::query()->where('workspace_id', $workspace->id)->where('expires_at', '>', now())->sum('credits');

        return max(0, $held - $this->own);
    }

    /** Remove the holds left by workers that died. */
    public function removeExpired(): int
    {
        return CreditHold::query()->where('expires_at', '<=', now())->toBase()->delete();
    }
}
