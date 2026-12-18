<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Models\Operations\ProviderSlo;
use App\Services\Integrations\Nodes\Cast;

/** Notice provider routes that miss their service level targets. */
final readonly class ProviderSloBreach implements AlertEvaluator
{
    public function __construct(private ProviderSlo $slo) {}

    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'provider_slo_breach';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 30];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $window = Cast::int($rule->setting('window_minutes', 30));
        $signals = [];

        foreach ($this->slo->routes($window) as $route) {
            if ($route['breaches'] !== []) {
                $signals[] = new AlertSignal($route['route'], sprintf('%s misses its targets (%s): %d%% of %d calls succeeded, p95 %s ms, in the last %d minutes.', $route['route'], implode(', ', $route['breaches']), (int) round($route['success_rate'] * 100), $route['calls'], $route['p95_ms'] ?? '-', $window), $route);
            }
        }

        return $signals;
    }
}
