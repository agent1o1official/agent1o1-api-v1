<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Billing\SubscriptionStatus;
use App\Models\Admin\AlertRule;
use App\Models\Billing\Subscription;
use App\Services\Integrations\Nodes\Cast;

/** Notice many subscriptions failing to pay. */
final readonly class PaymentFailures implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'payment_failures';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['min_past_due' => 5];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        $pastDue = Subscription::query()->where('status', SubscriptionStatus::PastDue)->count();

        return $pastDue < Cast::int($rule->setting('min_past_due', 5)) ? [] : [new AlertSignal('past_due', "{$pastDue} subscriptions are past due.", ['past_due' => $pastDue])];
    }
}
