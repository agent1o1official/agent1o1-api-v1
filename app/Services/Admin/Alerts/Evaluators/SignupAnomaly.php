<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Models\Admin\AlertRule;
use App\Models\Auth\User;
use App\Services\Integrations\Nodes\Cast;

/** Notice signups far above the usual rate, which can mean abuse. */
final readonly class SignupAnomaly implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'signup_anomaly';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['window_minutes' => 60, 'min_signups' => 20, 'factor' => 5.0];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $window = Cast::int($rule->setting('window_minutes', 60));
        $current = User::query()->where('created_at', '>=', now()->subMinutes($window))->count();
        $usual = User::query()->whereBetween('created_at', [now()->subDays(7), now()->subMinutes($window)])->count() / max(1, (7 * 24 * 60 - $window) / $window);

        if ($current < Cast::int($rule->setting('min_signups', 20)) || $current < Cast::float($rule->setting('factor', 5.0)) * max($usual, 1)) {
            return [];
        }

        return [new AlertSignal('signups', sprintf('%d people signed up in the last %d minutes, against about %.1f usually.', $current, $window, $usual), ['signups' => $current, 'usual' => round($usual, 1)])];
    }
}
