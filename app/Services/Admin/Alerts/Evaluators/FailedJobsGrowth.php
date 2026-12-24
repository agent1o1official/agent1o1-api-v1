<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\DB;

/** Notice failed jobs piling up. */
final readonly class FailedJobsGrowth implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'failed_jobs_growth';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 60, 'min_new' => 20];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $new = DB::table('failed_jobs')->where('failed_at', '>=', now()->subMinutes(Cast::int($rule->setting('window_minutes', 60))))->count();

        return $new < Cast::int($rule->setting('min_new', 20)) ? [] : [new AlertSignal('failed_jobs', "{$new} jobs failed in the last ".Cast::int($rule->setting('window_minutes', 60)).' minutes.', ['new_failed_jobs' => $new])];
    }
}
