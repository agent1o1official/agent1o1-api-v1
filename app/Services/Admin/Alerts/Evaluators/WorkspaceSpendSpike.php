<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\ActsOnFindings;
use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\SpendGuard;

/** Notice model spend that looks wrong, and pause a free or trial workspace that spikes. */
final readonly class WorkspaceSpendSpike implements ActsOnFindings, AlertEvaluator
{
    public function __construct(private SpendGuard $guard) {}

    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'workspace_spend_spike';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return [];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $signals = [];

        foreach ($this->guard->findings() as $finding) {
            $paused = $finding['code'] !== 'workspace_over_margin' && $this->guard->throttleIfUnpaid($finding['workspace_id']);
            $signals[] = new AlertSignal($finding['code'].':'.($finding['workspace_id'] ?? 'platform'), $finding['message'].($paused ? ' It was on free or trial credits, so it is paused until the end of the day.' : ''), ['workspace_id' => $finding['workspace_id'], 'code' => $finding['code'], 'paused' => $paused]);
        }

        return $signals;
    }

    /**
     * Look without pausing anyone.
     *
     * @return list<AlertSignal>
     */
    public function preview(AlertRule $rule): array
    {
        return array_map(fn (array $finding): AlertSignal => new AlertSignal($finding['code'].':'.($finding['workspace_id'] ?? 'platform'), $finding['message'], ['workspace_id' => $finding['workspace_id'], 'code' => $finding['code']]), $this->guard->findings());
    }
}
