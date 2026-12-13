<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Admin\AlertStatus;
use App\Models\Admin\AlertEvent;
use App\Models\Admin\AlertRule;
use App\Notifications\Admin\SecurityAlert;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Run every enabled rule: open an event for a new problem, count repeats of a known one, and resolve those that stopped.
 *
 * A new problem is mailed at once, a lasting one again after the rule's
 * cooldown, and a recovery only when the problem had been mailed; snoozed
 * rules still record but send nothing.
 */
final readonly class AlertEngine
{
    public function __construct(private AlertRules $rules) {}

    /**
     * Run.
     *
     * @return array{rules: int, fired: int, resolved: int, failed: int, notified: int}
     */
    public function run(): array
    {
        $this->rules->sync();
        $summary = ['rules' => 0, 'fired' => 0, 'resolved' => 0, 'failed' => 0, 'notified' => 0];

        foreach (AlertRule::query()->where('enabled', true)->orderBy('key')->get() as $rule) {
            $evaluator = $this->rules->evaluatorFor($rule);

            if (! $evaluator instanceof AlertEvaluator) {
                continue;
            }

            $summary['rules']++;

            try {
                $result = $this->reconcile($rule, $evaluator->evaluate($rule));
            } catch (Throwable $e) {
                report($e);
                $summary['failed']++;

                continue;
            }

            foreach (['fired', 'resolved', 'notified'] as $key) {
                $summary[$key] += $result[$key];
            }
        }

        return $summary;
    }

    /** Send a test of a rule's notification, so delivery can be checked. */
    public function sendTest(AlertRule $rule): bool
    {
        return $this->send('test', 'Test alert: '.Cast::string($rule->getAttribute('name')), ['rule' => $rule->getAttribute('key'), 'note' => 'This is a test. Nothing is wrong.']);
    }

    /**
     * Match a rule's signals against its open events.
     *
     * @param  list<AlertSignal>  $signals
     *
     * @return array{fired: int, resolved: int, notified: int}
     */
    private function reconcile(AlertRule $rule, array $signals): array
    {
        $open = AlertEvent::query()->where('alert_rule_id', $rule->id)->where('status', '!=', AlertStatus::Resolved)->get()->keyBy('fingerprint');
        $seen = [];
        $result = ['fired' => 0, 'resolved' => 0, 'notified' => 0];

        foreach ($signals as $signal) {
            $seen[$signal->fingerprint] = true;
            $event = $open->get($signal->fingerprint);

            if (! $event instanceof AlertEvent) {
                $event = AlertEvent::query()->create(['alert_rule_id' => $rule->id, 'fingerprint' => $signal->fingerprint, 'severity' => $signal->severity ?? $rule->severity, 'status' => AlertStatus::Open, 'title' => $signal->title, 'context' => $signal->context, 'first_fired_at' => now(), 'last_fired_at' => now(), 'occurrences' => 1]);
                $result['fired']++;
                $result['notified'] += $this->notify($rule, $event, 'new') ? 1 : 0;

                continue;
            }

            $event->update(['title' => $signal->title, 'context' => $signal->context, 'last_fired_at' => now(), 'occurrences' => $event->occurrences + 1]);

            if ($event->status === AlertStatus::Open && ($event->last_notified_at === null || $event->last_notified_at->addMinutes($rule->cooldown_minutes)->lte(now()))) {
                $result['notified'] += $this->notify($rule, $event, 'still happening') ? 1 : 0;
            }
        }

        foreach ($open as $fingerprint => $event) {
            if (isset($seen[$fingerprint])) {
                continue;
            }

            $event->update(['status' => AlertStatus::Resolved, 'resolved_at' => now()]);
            $result['resolved']++;

            if ($event->last_notified_at !== null) {
                $result['notified'] += $this->notify($rule, $event, 'recovered') ? 1 : 0;
            }
        }

        return $result;
    }

    /** Mail an event, unless its rule is snoozed, noting when. */
    private function notify(AlertRule $rule, AlertEvent $event, string $kind): bool
    {
        if ($rule->isSnoozed()) {
            return false;
        }

        $sent = $this->send(Cast::string($rule->getAttribute('key')), '['.strtoupper($event->severity->value).'] '.Cast::string($event->getAttribute('title')).($kind === 'new' ? '' : " ({$kind})"), [...$event->context ?? [], 'occurrences' => $event->occurrences]);

        if ($sent) {
            $event->update(['last_notified_at' => now()]);
        }

        return $sent;
    }

    /**
     * Mail the alert recipients.
     *
     * @param  array<string, mixed>  $context
     */
    private function send(string $event, string $summary, array $context): bool
    {
        $recipients = config()->array('super_admin_alerts.recipients.mail', []);

        if ($recipients === []) {
            return false;
        }

        try {
            Notification::route('mail', $recipients)->notify(new SecurityAlert($event, $summary, $context));
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        return true;
    }
}
