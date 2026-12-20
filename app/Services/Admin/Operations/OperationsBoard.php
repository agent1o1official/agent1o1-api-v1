<?php

declare(strict_types=1);

namespace App\Services\Admin\Operations;

use App\Contracts\Admin\HealthCheck;
use App\Enums\Admin\AlertSeverity;
use App\Enums\Admin\AlertStatus;
use App\Enums\Admin\BackupStatus;
use App\Enums\Admin\TaskCadence;
use App\Models\Admin\AlertEvent;
use App\Models\Admin\Backup;
use App\Models\Admin\OperationsTask;
use App\Models\Admin\OperationsTaskEntry;
use App\Models\Admin\ScheduledCommandRun;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SystemHealthSnapshot;
use App\Models\Billing\WebhookFailure;
use App\Models\Notifications\Announcement;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\Audit\AuditChainVerifier;
use App\Services\Admin\System\FailedJobs;
use App\Services\Admin\System\StuckWork;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/**
 * The operator's daily board: the platform's own checks, and the recurring tasks a person does, each done or due for its period.
 *
 * The starter tasks are made on first look; anyone can add their own.
 */
final readonly class OperationsBoard
{
    /** The platform checks a task can be tied to, so it counts as done while its check passes. */
    public const array CHECKS = ['scheduler', 'health', 'backups', 'failed_jobs', 'stuck_work', 'alerts', 'payment_webhooks', 'maintenance', 'audit_chain'];

    /** @var list<array{key: string, cadence: TaskCadence, title: string, description: string, check?: string, target?: string}> */
    private const array STARTER = [
        ['key' => 'setup.admin_team', 'cadence' => TaskCadence::Once, 'title' => 'Set up the admin team', 'description' => 'One account per person, the lowest role they need, two-factor on.', 'target' => 'admin-team'],
        ['key' => 'setup.preflight', 'cadence' => TaskCadence::Once, 'title' => 'Run the go-live check', 'description' => 'Run "php artisan super-admin:preflight" and fix anything it flags.'],
        ['key' => 'setup.backups', 'cadence' => TaskCadence::Once, 'title' => 'Turn backups on and check the first one', 'description' => 'Set the backup disk, then confirm the first backup completes.', 'target' => 'backups'],
        ['key' => 'setup.restore_test', 'cadence' => TaskCadence::Once, 'title' => 'Practise restoring a backup', 'description' => 'Follow the restore runbook once so you know it works before you need it.', 'target' => 'backups'],
        ['key' => 'setup.alerts', 'cadence' => TaskCadence::Once, 'title' => 'Set alert recipients', 'description' => 'Set SUPER_ADMIN_ALERT_EMAILS and send a test alert.', 'target' => 'alerts'],
        ['key' => 'setup.alert_rules', 'cadence' => TaskCadence::Once, 'title' => 'Review the alert rules', 'description' => 'Tune the default rules and confirm where alerts and the daily digest go.', 'target' => 'alerts'],
        ['key' => 'setup.stripe', 'cadence' => TaskCadence::Once, 'title' => 'Connect the Stripe webhook', 'description' => 'Add the webhook endpoint in Stripe and check that no events fail.', 'target' => 'billing-events'],
        ['key' => 'setup.ai_providers', 'cadence' => TaskCadence::Once, 'title' => 'Add AI provider keys and spend controls', 'description' => 'Add the provider keys, check prices, and set limits so costs cannot run away.', 'target' => 'ai-models'],
        ['key' => 'daily.scheduler', 'cadence' => TaskCadence::Daily, 'title' => 'Scheduler is running', 'description' => 'The scheduler runs every minute and drives alerts, backups and billing.', 'check' => 'scheduler', 'target' => 'system'],
        ['key' => 'daily.health', 'cadence' => TaskCadence::Daily, 'title' => 'Every service is healthy', 'description' => 'The latest system health snapshot.', 'check' => 'health', 'target' => 'system'],
        ['key' => 'daily.backups', 'cadence' => TaskCadence::Daily, 'title' => 'Last backup succeeded', 'description' => 'A backup should finish at least once a day.', 'check' => 'backups', 'target' => 'backups'],
        ['key' => 'daily.failed_jobs', 'cadence' => TaskCadence::Daily, 'title' => 'Clear failed jobs', 'description' => 'Retry or forget what failed; done on its own while nothing has.', 'check' => 'failed_jobs', 'target' => 'system'],
        ['key' => 'daily.stuck_work', 'cadence' => TaskCadence::Daily, 'title' => 'Nothing is stuck', 'description' => 'Runs, agent turns and waits that have taken too long.', 'check' => 'stuck_work', 'target' => 'system'],
        ['key' => 'daily.alerts', 'cadence' => TaskCadence::Daily, 'title' => 'No open alerts', 'description' => 'Alerts that are open or acknowledged but not resolved.', 'check' => 'alerts', 'target' => 'alerts'],
        ['key' => 'daily.payment_webhooks', 'cadence' => TaskCadence::Daily, 'title' => 'Fix failing payment webhooks', 'description' => 'Replay or resolve them; done on its own while none fail.', 'check' => 'payment_webhooks', 'target' => 'billing-events'],
        ['key' => 'daily.maintenance', 'cadence' => TaskCadence::Daily, 'title' => 'App is open for changes', 'description' => 'Warns while a read-only maintenance window is open, so it is not left on.', 'check' => 'maintenance', 'target' => 'maintenance'],
        ['key' => 'daily.dashboard', 'cadence' => TaskCadence::Daily, 'title' => 'Glance at the dashboard', 'description' => 'Look for anything unusual in signups, runs and revenue.', 'target' => 'dashboard'],
        ['key' => 'daily.runs', 'cadence' => TaskCadence::Daily, 'title' => 'Check failed runs', 'description' => 'Look at the failure rate and any sudden spike.', 'target' => 'runs'],
        ['key' => 'weekly.audit_chain', 'cadence' => TaskCadence::Weekly, 'title' => 'Confirm the audit log is intact', 'description' => 'Done on its own while the hash chain verifies.', 'check' => 'audit_chain', 'target' => 'audit'],
        ['key' => 'weekly.revenue', 'cadence' => TaskCadence::Weekly, 'title' => 'Review revenue and churn', 'description' => 'MRR, churn, failed payments and trials ending.', 'target' => 'revenue'],
        ['key' => 'weekly.margins', 'cadence' => TaskCadence::Weekly, 'title' => 'Check AI margins', 'description' => 'Make sure no customer or model is losing money.', 'target' => 'unit-economics'],
        ['key' => 'weekly.recommendations', 'cadence' => TaskCadence::Weekly, 'title' => 'Read the recommendations', 'description' => 'Act on or dismiss what the analyst suggests.', 'target' => 'recommendations'],
        ['key' => 'weekly.audit', 'cadence' => TaskCadence::Weekly, 'title' => 'Skim the audit log', 'description' => 'Look at privileged changes for anything you don\'t recognise.', 'target' => 'audit'],
        ['key' => 'weekly.referrals', 'cadence' => TaskCadence::Weekly, 'title' => 'Approve pending referral rewards', 'description' => 'Approve or reject rewards waiting for a decision.', 'target' => 'referrals'],
        ['key' => 'weekly.admin_team', 'cadence' => TaskCadence::Weekly, 'title' => 'Review the admin team', 'description' => 'Remove people who left and look for sessions you don\'t recognise.', 'target' => 'admin-team'],
        ['key' => 'weekly.catalog', 'cadence' => TaskCadence::Weekly, 'title' => 'Check connector health', 'description' => 'Look for connectors or nodes that are failing.', 'target' => 'catalog'],
        ['key' => 'weekly.broadcasts', 'cadence' => TaskCadence::Weekly, 'title' => 'Check scheduled broadcasts', 'description' => 'Look over campaigns and announcements before they go out.', 'target' => 'broadcasts'],
        ['key' => 'monthly.restore_test', 'cadence' => TaskCadence::Monthly, 'title' => 'Test a backup restore', 'description' => 'Restore a recent backup into a throwaway environment.', 'target' => 'backups'],
        ['key' => 'monthly.access', 'cadence' => TaskCadence::Monthly, 'title' => 'Review everyone\'s access', 'description' => 'Remove roles and accounts no longer needed.', 'target' => 'admin-team'],
        ['key' => 'monthly.alert_rules', 'cadence' => TaskCadence::Monthly, 'title' => 'Tune the alert rules', 'description' => 'Retire rules that never fire or fire too often.', 'target' => 'alerts'],
        ['key' => 'monthly.prices', 'cadence' => TaskCadence::Monthly, 'title' => 'Review model prices and plans', 'description' => 'Check model prices, plans and credit packs are still right.', 'target' => 'pricing'],
        ['key' => 'monthly.updates', 'cadence' => TaskCadence::Monthly, 'title' => 'Apply updates and migrations', 'description' => 'Update dependencies and run any pending migrations on a schedule you choose.'],
    ];

    public function __construct(private AdminAudit $audit, private FailedJobs $failedJobs, private StuckWork $stuck, private AuditChainVerifier $chain) {}

    /**
     * Build the board; the due count leaves out tasks assigned to another admin than the viewer.
     *
     * @return array{checks: list<array{key: string, title: string, ok: bool, detail: string}>, tasks: list<array<string, mixed>>, due: int}
     */
    public function board(?SuperAdmin $viewer = null): array
    {
        $this->sync();
        $now = now();
        $tasks = [];

        $checks = $this->checks();
        $passing = array_column(array_filter($checks, fn (array $check): bool => $check['ok']), 'key');

        foreach (OperationsTask::query()->where('enabled', true)->orderBy('sort_order')->orderBy('title')->get() as $task) {
            $tasks[] = $this->state($task, $now, $passing);
        }

        $mine = array_filter($tasks, fn (array $task): bool => ! $viewer instanceof SuperAdmin || $task['assigned_to'] === null || $task['assigned_to'] === $viewer->id);

        return ['checks' => $checks, 'tasks' => $tasks, 'due' => count(array_filter($mine, fn (array $task): bool => in_array($task['state'], ['due', 'overdue'], true))) + count(array_filter($checks, fn (array $check): bool => ! $check['ok']))];
    }

    /** Mark a task done for this period. */
    public function complete(SuperAdmin $actor, OperationsTask $task, ?string $note): OperationsTaskEntry
    {
        $entry = OperationsTaskEntry::query()->create(['operations_task_id' => $task->id, 'type' => 'completed', 'period' => $task->cadence->period(now()), 'note' => $note, 'super_admin_id' => $actor->id]);
        $this->audit->record($actor, 'operations.task.completed', $task, after: ['period' => $entry->getAttribute('period')]);

        return $entry;
    }

    /** Undo this period's completion. */
    public function reopen(SuperAdmin $actor, OperationsTask $task): void
    {
        OperationsTaskEntry::query()->where('operations_task_id', $task->id)->where('type', 'completed')->where('period', $task->cadence->period(now()))->delete();
        $this->audit->record($actor, 'operations.task.reopened', $task);
    }

    /** Put a task off until a moment. */
    public function snooze(SuperAdmin $actor, OperationsTask $task, CarbonInterface $until): void
    {
        OperationsTaskEntry::query()->create(['operations_task_id' => $task->id, 'type' => 'snoozed', 'period' => $task->cadence->period(now()), 'snoozed_until' => $until, 'super_admin_id' => $actor->id]);
        $this->audit->record($actor, 'operations.task.snoozed', $task, after: ['until' => $until->toIso8601String()]);
    }

    /** Make the starter tasks that don't exist yet, leaving ones someone changed as they are, getting how many were made. */
    public function sync(): int
    {
        $existing = OperationsTask::query()->whereNotNull('key')->pluck('key')->all();
        $added = 0;

        foreach (self::STARTER as $position => $task) {
            if (in_array($task['key'], $existing, true)) {
                continue;
            }

            OperationsTask::query()->create(['key' => $task['key'], 'title' => $task['title'], 'description' => $task['description'], 'cadence' => $task['cadence'], 'sort_order' => ($position + 1) * 10, 'check' => $task['check'] ?? null, 'target' => $task['target'] ?? null]);
            $added++;
        }

        return $added;
    }

    /**
     * Get a task's state for this period; a task tied to a passing check is done on its own.
     *
     * @param  list<string>  $passing
     *
     * @return array<string, mixed>
     */
    private function state(OperationsTask $task, CarbonInterface $now, array $passing): array
    {
        $check = $task->getAttribute('check');

        $period = $task->cadence->period($now);
        $done = OperationsTaskEntry::query()->with('admin')->where('operations_task_id', $task->id)->where('type', 'completed')->where('period', $period)->latest()->first();
        $snoozed = OperationsTaskEntry::query()->where('operations_task_id', $task->id)->where('type', 'snoozed')->where('snoozed_until', '>', $now)->exists();
        $dueAt = $task->dueAt($now);

        return [
            'id' => $task->id,
            'key' => $task->getAttribute('key'),
            'title' => $task->getAttribute('title'),
            'description' => $task->getAttribute('description'),
            'cadence' => $task->cadence->value,
            'check' => $check,
            'target' => $task->getAttribute('target'),
            'assigned_to' => $task->assigned_to,
            'due_at' => $dueAt,
            'state' => match (true) {
                $done instanceof OperationsTaskEntry => 'done',
                is_string($check) && in_array($check, $passing, true) => 'done',
                $snoozed => 'snoozed',
                $dueAt instanceof CarbonImmutable && $now->gte($dueAt) => 'overdue',
                default => 'due',
            },
            'done_automatically' => ! $done instanceof OperationsTaskEntry && is_string($check) && in_array($check, $passing, true),
            'done_by' => $done?->admin?->name,
            'done_at' => $done?->created_at,
        ];
    }

    /**
     * Run the platform's own checks.
     *
     * @return list<array{key: string, title: string, ok: bool, detail: string}>
     */
    private function checks(): array
    {
        $lastRun = ScheduledCommandRun::query()->latest('started_at')->first();
        $health = SystemHealthSnapshot::query()->latest()->first();
        $backup = Backup::query()->where('status', BackupStatus::Completed)->latest('finished_at')->first();
        $failed = $this->failedJobs->count();
        $stuck = $this->stuck->report()['total'];
        $critical = AlertEvent::query()->where('status', '!=', AlertStatus::Resolved)->where('severity', AlertSeverity::Critical)->count();
        $webhooks = WebhookFailure::query()->whereNull('resolved_at')->count();
        $maintenance = Announcement::query()->where('type', 'maintenance')->where('blocks_writes', true)->whereNotNull('published_at')->where('starts_at', '<=', now())->where('ends_at', '>', now())->exists();
        /** @var array{intact: bool, checked: int, break: ?array{message: string}} $chain */
        $chain = Cache::remember('operations.audit_chain', 600, fn (): array => $this->chain->verify());

        return [
            ['key' => 'scheduler', 'title' => 'Scheduler is running', 'ok' => $lastRun instanceof ScheduledCommandRun && $lastRun->started_at->gt(now()->subMinutes(5)), 'detail' => $lastRun instanceof ScheduledCommandRun ? 'Last started '.$lastRun->started_at->diffForHumans().'.' : 'Nothing has run yet.'],
            ['key' => 'health', 'title' => 'Every service is healthy', 'ok' => $health instanceof SystemHealthSnapshot && $health->getAttribute('status') === HealthCheck::HEALTHY, 'detail' => $health instanceof SystemHealthSnapshot ? 'Latest snapshot: '.Cast::string($health->getAttribute('status')).'.' : 'No snapshot yet.'],
            ['key' => 'backups', 'title' => 'A backup finished in the last day', 'ok' => ! config()->boolean('backups.enabled') || ($backup instanceof Backup && $backup->finished_at?->gt(now()->subHours(26))), 'detail' => config()->boolean('backups.enabled') ? ($backup instanceof Backup ? 'Last backup '.$backup->finished_at?->diffForHumans().'.' : 'No backup yet.') : 'Backups are turned off.'],
            ['key' => 'failed_jobs', 'title' => 'No failed jobs', 'ok' => $failed === 0, 'detail' => "{$failed} failed jobs."],
            ['key' => 'stuck_work', 'title' => 'Nothing is stuck', 'ok' => $stuck === 0, 'detail' => "{$stuck} items look stuck."],
            ['key' => 'alerts', 'title' => 'No critical alerts open', 'ok' => $critical === 0, 'detail' => "{$critical} critical alerts open."],
            ['key' => 'payment_webhooks', 'title' => 'Payment webhooks are arriving', 'ok' => $webhooks === 0, 'detail' => "{$webhooks} payment webhooks are failing."],
            ['key' => 'maintenance', 'title' => 'The app is not read-only', 'ok' => ! $maintenance, 'detail' => $maintenance ? 'A maintenance window is blocking member writes.' : 'Members can make changes.'],
            ['key' => 'audit_chain', 'title' => 'The audit log is intact', 'ok' => $chain['intact'], 'detail' => $chain['intact'] ? "{$chain['checked']} entries verified." : 'The hash chain is broken: '.($chain['break']['message'] ?? 'unknown').'.'],
        ];
    }

    /**
     * Count what needs doing, for the panel's badge.
     *
     * @return array{due: int, overdue: int, done: int, snoozed: int, failing_checks: int}
     */
    public function summary(?SuperAdmin $viewer = null): array
    {
        $board = $this->board($viewer);
        $mine = array_filter($board['tasks'], fn (array $task): bool => ! $viewer instanceof SuperAdmin || $task['assigned_to'] === null || $task['assigned_to'] === $viewer->id);
        $states = array_count_values(array_map(fn (array $task): string => Cast::string($task['state']), $mine));

        return ['due' => ($states['due'] ?? 0) + ($states['overdue'] ?? 0), 'overdue' => $states['overdue'] ?? 0, 'done' => $states['done'] ?? 0, 'snoozed' => $states['snoozed'] ?? 0, 'failing_checks' => count(array_filter($board['checks'], fn (array $check): bool => ! $check['ok']))];
    }
}
