<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts\Evaluators;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Admin\AlertSeverity;
use App\Models\Admin\AlertRule;
use App\Models\Billing\WebhookFailure;
use App\Services\Integrations\Nodes\Cast;

/** Notice payment gateway events billing could not handle. */
final readonly class WebhookFailures implements AlertEvaluator
{
    /** Get the rule type it answers. */
    public static function type(): string
    {
        return 'webhook_failure';
    }

    /**
     * Get the thresholds it uses when a rule doesn't set them.
     *
     * @return array<string, int|float>
     */
    public static function defaults(): array
    {
        return ['critical_after_attempts' => 3];
    }

    /**
     * Look now.
     *
     * @return list<AlertSignal>
     */
    public function evaluate(AlertRule $rule): array
    {
        return array_values(WebhookFailure::query()->unresolved()->latest('last_failed_at')->limit(50)->get()
            ->map(fn (WebhookFailure $failure): AlertSignal => new AlertSignal(
                "{$failure->gateway->value}:{$failure->event_id}",
                "{$failure->gateway->label()} event ".($failure->type ?? 'unknown')." could not be processed ({$failure->attempts} attempt(s)).",
                ['gateway' => $failure->gateway->value, 'event_id' => $failure->event_id, 'type' => $failure->type, 'error' => $failure->error, 'attempts' => $failure->attempts],
                $failure->attempts >= Cast::int($rule->setting('critical_after_attempts', 3)) ? AlertSeverity::Critical : null,
            ))->all());
    }
}
