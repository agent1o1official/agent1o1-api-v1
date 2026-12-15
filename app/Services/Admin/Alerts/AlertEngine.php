<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Contracts\Admin\ActsOnFindings;
use App\Contracts\Admin\AlertEvaluator;
use App\Data\Admin\AlertSignal;
use App\Enums\Admin\AlertSeverity;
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
final class AlertEngine
{
    /** @var list<array{rule: AlertRule, event: AlertEvent, kind: string}> */
    private array $outbox = [];

    public function __construct(private readonly AlertRules $rules) {}

    /**
     * Run.
     *
     * @return array{rules: int, fired: int, resolved: int, failed: int, notified: int}
     */
    public function run(): array
    {
        $this->rules->sync();
        $this->outbox = [];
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

            foreach (['fired', 'resolved'] as $key) {
                $summary[$key] += $result[$key];
            }
        }

        $summary['notified'] = $this->flush();

        return $summary;
    }

    /**
     * Get what a rule would report now, and whether each is already an open alert, without recording, sending or doing anything.
     *
     * @return list<array{title: string, severity: string, context: array<string, mixed>, already_open: bool}>
     */
    public function dryRun(AlertRule $rule): array
    {
        $evaluator = $this->rules->evaluatorFor($rule);
        $signals = match (true) {
            $evaluator instanceof ActsOnFindings => $evaluator->preview($rule),
            $evaluator instanceof AlertEvaluator => $evaluator->evaluate($rule),
            default => [],
        };
        $open = AlertEvent::query()->where('alert_rule_id', $rule->id)->where('status', '!=', AlertStatus::Resolved)->pluck('fingerprint')->all();

        return array_map(fn (AlertSignal $signal): array => ['title' => $signal->title, 'severity' => ($signal->severity ?? $rule->severity)->value, 'context' => $signal->context, 'already_open' => in_array($signal->fingerprint, $open, true)], $signals);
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
     * @return array{fired: int, resolved: int}
     */
    private function reconcile(AlertRule $rule, array $signals): array
    {
        $open = AlertEvent::query()->where('alert_rule_id', $rule->id)->where('status', '!=', AlertStatus::Resolved)->get()->keyBy('fingerprint');
        $seen = [];
        $result = ['fired' => 0, 'resolved' => 0];

        foreach ($signals as $signal) {
            $seen[$signal->fingerprint] = true;
            $event = $open->get($signal->fingerprint);

            if (! $event instanceof AlertEvent) {
                $event = AlertEvent::query()->create(['alert_rule_id' => $rule->id, 'fingerprint' => $signal->fingerprint, 'severity' => $signal->severity ?? $rule->severity, 'status' => AlertStatus::Open, 'title' => $signal->title, 'context' => $signal->context, 'first_fired_at' => now(), 'last_fired_at' => now(), 'occurrences' => 1]);
                $result['fired']++;
                $this->queue($rule, $event, 'new');

                continue;
            }

            $event->update(['title' => $signal->title, 'context' => $signal->context, 'last_fired_at' => now(), 'occurrences' => $event->occurrences + 1]);

            $this->considerRepeat($rule, $event);
        }

        foreach ($open as $fingerprint => $event) {
            if (isset($seen[$fingerprint])) {
                continue;
            }

            $event->update(['status' => AlertStatus::Resolved, 'resolved_at' => now()]);
            $result['resolved']++;

            if ($event->last_notified_at !== null) {
                $this->queue($rule, $event, 'recovered');
            }
        }

        return $result;
    }

    /** Escalate an open event nobody acknowledged in time, or repeat it once its cooldown has passed. */
    private function considerRepeat(AlertRule $rule, AlertEvent $event): void
    {
        if ($event->status !== AlertStatus::Open) {
            return;
        }

        $escalateAfter = Cast::int($rule->setting('escalate_after_minutes', config()->integer('super_admin_alerts.engine.escalate_after_minutes', 60)));

        if ($escalateAfter > 0 && $event->getAttribute('escalated_at') === null && $event->severity !== AlertSeverity::Critical && $event->first_fired_at->lte(now()->subMinutes($escalateAfter))) {
            $this->queue($rule, $event, 'escalated');

            return;
        }

        if ($event->last_notified_at === null || $event->last_notified_at->addMinutes($rule->cooldown_minutes)->lte(now())) {
            $this->queue($rule, $event, 'still happening');
        }
    }

    /** Hold a notice to send at the end of the run; snoozed rules send nothing, and quiet hours hold back all but critical and escalated ones. */
    private function queue(AlertRule $rule, AlertEvent $event, string $kind): void
    {
        $loud = $event->severity === AlertSeverity::Critical || $kind === 'escalated';

        if ($rule->isSnoozed() || (! $loud && $this->inQuietHours())) {
            return;
        }

        $this->outbox[] = ['rule' => $rule, 'event' => $event, 'kind' => $kind];
    }

    /** Send the held notices, as one digest when there are many, getting how many messages went out. */
    private function flush(): int
    {
        $outbox = $this->outbox;
        $this->outbox = [];

        if ($outbox === []) {
            return 0;
        }

        if (count($outbox) > config()->integer('super_admin_alerts.engine.digest_threshold', 3)) {
            $lines = array_map(fn (array $item): string => '['.strtoupper($item['kind'] === 'escalated' ? 'critical' : $item['event']->severity->value).'] '.Cast::string($item['event']->getAttribute('title')).($item['kind'] === 'new' ? '' : " ({$item['kind']})"), $outbox);

            if (! $this->send('digest', count($outbox).' alerts need attention', ['alerts' => implode("\n", $lines)])) {
                return 0;
            }

            foreach ($outbox as $item) {
                $this->markSent($item['event'], $item['kind']);
            }

            return 1;
        }

        $sent = 0;

        foreach ($outbox as $item) {
            $event = $item['event'];
            $severity = $item['kind'] === 'escalated' ? 'CRITICAL' : strtoupper($event->severity->value);
            $prefix = $item['kind'] === 'escalated' ? 'Unacknowledged: ' : '';

            if ($this->send(Cast::string($item['rule']->getAttribute('key')), "[{$severity}] {$prefix}".Cast::string($event->getAttribute('title')).(in_array($item['kind'], ['new', 'escalated'], true) ? '' : " ({$item['kind']})"), [...$event->context ?? [], 'occurrences' => $event->occurrences])) {
                $this->markSent($event, $item['kind']);
                $sent++;
            }
        }

        return $sent;
    }

    /** Note that an event's notice went out. */
    private function markSent(AlertEvent $event, string $kind): void
    {
        $event->update(['last_notified_at' => now(), ...($kind === 'escalated' ? ['escalated_at' => now()] : [])]);
    }

    /** Determine whether it is within the configured quiet hours now. */
    private function inQuietHours(): bool
    {
        if (! config()->boolean('super_admin_alerts.engine.quiet_hours.enabled')) {
            return false;
        }

        $now = now(config()->string('super_admin_alerts.engine.quiet_hours.timezone', 'UTC'))->format('H:i');
        $start = config()->string('super_admin_alerts.engine.quiet_hours.start', '22:00');
        $end = config()->string('super_admin_alerts.engine.quiet_hours.end', '07:00');

        return $start <= $end ? ($now >= $start && $now < $end) : ($now >= $start || $now < $end);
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
