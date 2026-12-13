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
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Admin\System\FailedJobs;
use App\Services\Admin\System\StuckWork;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonInterface;

/**
 * The operator's daily board: the platform's own checks, and the recurring tasks a person does, each done or due for its period.
 *
 * The starter tasks are made on first look; anyone can add their own.
 */
final readonly class OperationsBoard
{
    /** @var list<array{key: string, cadence: TaskCadence, title: string, description: string}> */
    private const array STARTER = [
        ['key' => 'setup.admin_team', 'cadence' => TaskCadence::Once, 'title' => 'Set up the admin team', 'description' => 'One account per person, the lowest role they need, two-factor on.'],
        ['key' => 'setup.backups', 'cadence' => TaskCadence::Once, 'title' => 'Turn backups on and check the first one', 'description' => 'Set the backup disk, then confirm the first backup completes.'],
        ['key' => 'setup.alerts', 'cadence' => TaskCadence::Once, 'title' => 'Set alert recipients', 'description' => 'Set SUPER_ADMIN_ALERT_EMAILS and send a test alert.'],
        ['key' => 'daily.dashboard', 'cadence' => TaskCadence::Daily, 'title' => 'Glance at the dashboard', 'description' => 'Look for anything unusual in signups, runs and revenue.'],
        ['key' => 'weekly.revenue', 'cadence' => TaskCadence::Weekly, 'title' => 'Review revenue and churn', 'description' => 'MRR, churn, failed payments and trials ending.'],
        ['key' => 'weekly.audit', 'cadence' => TaskCadence::Weekly, 'title' => 'Skim the audit log', 'description' => 'Look at privileged changes for anything you don\'t recognise.'],
        ['key' => 'monthly.restore_test', 'cadence' => TaskCadence::Monthly, 'title' => 'Test a backup restore', 'description' => 'Restore a recent backup into a throwaway environment.'],
        ['key' => 'monthly.access', 'cadence' => TaskCadence::Monthly, 'title' => 'Review everyone\'s access', 'description' => 'Remove roles and accounts no longer needed.'],
        ['key' => 'monthly.prices', 'cadence' => TaskCadence::Monthly, 'title' => 'Review model prices and plans', 'description' => 'Check model prices, plans and credit packs are still right.'],
    ];

    public function __construct(private AdminAudit $audit, private FailedJobs $failedJobs, private StuckWork $stuck) {}

    /**
     * Build the board.
     *
     * @return array{checks: list<array{key: string, title: string, ok: bool, detail: string}>, tasks: list<array<string, mixed>>, due: int}
     */
    public function board(): array
    {
        $this->sync();
        $now = now();
        $tasks = [];

        foreach (OperationsTask::query()->where('enabled', true)->orderBy('sort_order')->orderBy('title')->get() as $task) {
            $tasks[] = $this->state($task, $now);
        }

        $checks = $this->checks();

        return ['checks' => $checks, 'tasks' => $tasks, 'due' => count(array_filter($tasks, fn (array $task): bool => $task['state'] === 'due')) + count(array_filter($checks, fn (array $check): bool => ! $check['ok']))];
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

    /** Make the starter tasks that don't exist yet. */
    public function sync(): void
    {
        foreach (self::STARTER as $position => $task) {
            OperationsTask::query()->firstOrCreate(['key' => $task['key']], ['title' => $task['title'], 'description' => $task['description'], 'cadence' => $task['cadence'], 'sort_order' => $position]);
        }
    }

    /**
     * Get a task's state for this period.
     *
     * @return array<string, mixed>
     */
    private function state(OperationsTask $task, CarbonInterface $now): array
    {
        $period = $task->cadence->period($now);
        $done = OperationsTaskEntry::query()->with('admin')->where('operations_task_id', $task->id)->where('type', 'completed')->where('period', $period)->latest()->first();
        $snoozed = OperationsTaskEntry::query()->where('operations_task_id', $task->id)->where('type', 'snoozed')->where('snoozed_until', '>', $now)->exists();

        return [
            'id' => $task->id,
            'key' => $task->getAttribute('key'),
            'title' => $task->getAttribute('title'),
            'description' => $task->getAttribute('description'),
            'cadence' => $task->cadence->value,
            'state' => $done instanceof OperationsTaskEntry ? 'done' : ($snoozed ? 'snoozed' : 'due'),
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

        return [
            ['key' => 'scheduler', 'title' => 'Scheduler is running', 'ok' => $lastRun instanceof ScheduledCommandRun && $lastRun->started_at->gt(now()->subMinutes(5)), 'detail' => $lastRun instanceof ScheduledCommandRun ? 'Last started '.$lastRun->started_at->diffForHumans().'.' : 'Nothing has run yet.'],
            ['key' => 'health', 'title' => 'Every service is healthy', 'ok' => $health instanceof SystemHealthSnapshot && $health->getAttribute('status') === HealthCheck::HEALTHY, 'detail' => $health instanceof SystemHealthSnapshot ? 'Latest snapshot: '.Cast::string($health->getAttribute('status')).'.' : 'No snapshot yet.'],
            ['key' => 'backups', 'title' => 'A backup finished in the last day', 'ok' => ! config()->boolean('backups.enabled') || ($backup instanceof Backup && $backup->finished_at?->gt(now()->subHours(26))), 'detail' => config()->boolean('backups.enabled') ? ($backup instanceof Backup ? 'Last backup '.$backup->finished_at?->diffForHumans().'.' : 'No backup yet.') : 'Backups are turned off.'],
            ['key' => 'failed_jobs', 'title' => 'No failed jobs', 'ok' => $failed === 0, 'detail' => "{$failed} failed jobs."],
            ['key' => 'stuck_work', 'title' => 'Nothing is stuck', 'ok' => $stuck === 0, 'detail' => "{$stuck} items look stuck."],
            ['key' => 'alerts', 'title' => 'No critical alerts open', 'ok' => $critical === 0, 'detail' => "{$critical} critical alerts open."],
        ];
    }
}
