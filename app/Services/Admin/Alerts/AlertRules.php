<?php

declare(strict_types=1);

namespace App\Services\Admin\Alerts;

use App\Contracts\Admin\AlertEvaluator;
use App\Enums\Admin\AlertSeverity;
use App\Models\Admin\AlertRule;
use App\Services\Admin\Alerts\Evaluators\AdminSecurity;
use App\Services\Admin\Alerts\Evaluators\AuditChainBroken;
use App\Services\Admin\Alerts\Evaluators\BackupsUnhealthy;
use App\Services\Admin\Alerts\Evaluators\ChannelFailureRate;
use App\Services\Admin\Alerts\Evaluators\FailedJobsGrowth;
use App\Services\Admin\Alerts\Evaluators\FailedRunsSpike;
use App\Services\Admin\Alerts\Evaluators\InternalModelCannotRun;
use App\Services\Admin\Alerts\Evaluators\PaymentFailures;
use App\Services\Admin\Alerts\Evaluators\ProviderPaused;
use App\Services\Admin\Alerts\Evaluators\ProviderSloBreach;
use App\Services\Admin\Alerts\Evaluators\QueueBacklog;
use App\Services\Admin\Alerts\Evaluators\SchedulerDead;
use App\Services\Admin\Alerts\Evaluators\ServiceDown;
use App\Services\Admin\Alerts\Evaluators\SignupAnomaly;
use App\Services\Admin\Alerts\Evaluators\WebhookFailures;
use App\Services\Admin\Alerts\Evaluators\WorkspaceSpendSpike;
use App\Services\Integrations\Nodes\Cast;

/** The built-in alert rules: which evaluator answers each, its name, loudness and cooldown, created on first use. */
final readonly class AlertRules
{
    /** @var array<string, array{class: class-string<AlertEvaluator>, name: string, severity: AlertSeverity, cooldown: int}> */
    private const array BUILT_IN = [
        'failed_runs_spike' => ['class' => FailedRunsSpike::class, 'name' => 'Failed runs spike', 'severity' => AlertSeverity::Warning, 'cooldown' => 60],
        'queue_backlog' => ['class' => QueueBacklog::class, 'name' => 'Queue backlog', 'severity' => AlertSeverity::Warning, 'cooldown' => 30],
        'scheduler_dead' => ['class' => SchedulerDead::class, 'name' => 'Scheduler not running', 'severity' => AlertSeverity::Critical, 'cooldown' => 30],
        'failed_jobs_growth' => ['class' => FailedJobsGrowth::class, 'name' => 'Failed jobs growing', 'severity' => AlertSeverity::Warning, 'cooldown' => 60],
        'service_down' => ['class' => ServiceDown::class, 'name' => 'Service down', 'severity' => AlertSeverity::Critical, 'cooldown' => 30],
        'admin_security' => ['class' => AdminSecurity::class, 'name' => 'Super admin sign-in trouble', 'severity' => AlertSeverity::Warning, 'cooldown' => 60],
        'audit_chain_broken' => ['class' => AuditChainBroken::class, 'name' => 'Audit log integrity', 'severity' => AlertSeverity::Critical, 'cooldown' => 720],
        'provider_paused' => ['class' => ProviderPaused::class, 'name' => 'Provider paused', 'severity' => AlertSeverity::Info, 'cooldown' => 1440],
        'payment_failures' => ['class' => PaymentFailures::class, 'name' => 'Payment failures', 'severity' => AlertSeverity::Warning, 'cooldown' => 360],
        'signup_anomaly' => ['class' => SignupAnomaly::class, 'name' => 'Signup anomaly', 'severity' => AlertSeverity::Warning, 'cooldown' => 120],
        'webhook_failure' => ['class' => WebhookFailures::class, 'name' => 'Payment webhook failure', 'severity' => AlertSeverity::Warning, 'cooldown' => 120],
        'workspace_spend_spike' => ['class' => WorkspaceSpendSpike::class, 'name' => 'Model spend spike', 'severity' => AlertSeverity::Warning, 'cooldown' => 360],
        'channel_failure_rate' => ['class' => ChannelFailureRate::class, 'name' => 'Channel replies failing', 'severity' => AlertSeverity::Warning, 'cooldown' => 60],
        'internal_model_cannot_run' => ['class' => InternalModelCannotRun::class, 'name' => 'Built-in model can\'t run', 'severity' => AlertSeverity::Critical, 'cooldown' => 360],
        'backups_unhealthy' => ['class' => BackupsUnhealthy::class, 'name' => 'Backups unhealthy', 'severity' => AlertSeverity::Critical, 'cooldown' => 720],
        'provider_slo_breach' => ['class' => ProviderSloBreach::class, 'name' => 'Provider misses its targets', 'severity' => AlertSeverity::Warning, 'cooldown' => 60],
    ];

    /** Create the built-in rules that don't exist yet. */
    public function sync(): void
    {
        foreach (self::BUILT_IN as $key => $definition) {
            AlertRule::query()->firstOrCreate(['key' => $key], ['name' => $definition['name'], 'type' => $key, 'config' => $definition['class']::defaults(), 'severity' => $definition['severity'], 'cooldown_minutes' => $definition['cooldown'], 'enabled' => true]);
        }
    }

    /**
     * Get the threshold names a rule may be tuned with.
     *
     * @return list<string>
     */
    public function tunableKeys(AlertRule $rule): array
    {
        $class = self::BUILT_IN[Cast::string($rule->getAttribute('type'))]['class'] ?? null;

        return $class === null ? [] : array_keys($class::defaults());
    }

    /** Build the evaluator for a rule, or null for an unknown type. */
    public function evaluatorFor(AlertRule $rule): ?AlertEvaluator
    {
        $class = self::BUILT_IN[Cast::string($rule->getAttribute('type'))]['class'] ?? null;

        return $class === null ? null : resolve($class);
    }
}
