<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Runs\RunStatus;
use App\Models\Admin\AlertRule;
use App\Models\Runs\Run;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;

/** Notice far more runs failing than at this time in past weeks. */
final readonly class FailedRunsSpike implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'failed_runs_spike';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 15, 'min_failures' => 5, 'factor' => 3.0, 'baseline_weeks' => 4];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $window = Cast::int($rule->setting('window_minutes', 15));
        $weeks = max(1, Cast::int($rule->setting('baseline_weeks', 4)));
        $current = $this->failures(now()->subMinutes($window), now());

        if ($current < Cast::int($rule->setting('min_failures', 5))) {
            return [];
        }

        $baseline = 0;

        for ($week = 1; $week <= $weeks; $week++) {
            $baseline += $this->failures(now()->subWeeks($week)->subMinutes($window), now()->subWeeks($week));
        }

        $average = $baseline / $weeks;

        if ($current < Cast::float($rule->setting('factor', 3.0)) * max($average, 1)) {
            return [];
        }

        return [new AlertSignal('platform', sprintf('%d runs failed in the last %d minutes, against about %.1f at this time of week.', $current, $window, $average), ['failed_runs' => $current, 'baseline_average' => round($average, 1)])];
    }

    /** Count failed runs between two moments. */
    private function failures(CarbonInterface $from, CarbonInterface $to): int
    {
        return Run::query()->where('status', RunStatus::Failed)->whereBetween('updated_at', [$from, $to])->count();
    }
}
