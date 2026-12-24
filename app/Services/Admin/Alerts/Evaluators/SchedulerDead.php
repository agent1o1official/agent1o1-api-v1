<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Models\Admin\ScheduledCommandRun;
use App\Services\Integrations\Nodes\Cast;

/** Notice the scheduler has stopped. */
final readonly class SchedulerDead implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'scheduler_dead';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['stale_seconds' => 300];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $last = ScheduledCommandRun::query()->latest('started_at')->first();

        if (! $last instanceof ScheduledCommandRun || $last->started_at->gt(now()->subSeconds(Cast::int($rule->setting('stale_seconds', 300))))) {
            return [];
        }

        return [new AlertSignal('scheduler', 'Nothing scheduled has started since '.$last->started_at->toIso8601String().'; the scheduler looks stopped.', ['last_started_at' => $last->started_at->toIso8601String()])];
    }
}
