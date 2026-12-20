<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Jobs\Admin\RunBackupJob;
use App\Models\Admin\Backup;
use App\Models\Admin\OperationsTask;
use App\Notifications\Admin\SecurityAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = superAdmin();
    $this->headers = superAdminHeaders($this->admin);
});

it('records a failed backup when the database cannot be dumped, and refuses a link to it', function (): void {
    Storage::fake('local');

    $id = $this->postJson('/api/super-admin/v1/backups', [], $this->headers)->assertCreated()->assertJsonPath('data.status', 'failed')->json('data.id');

    expect(Backup::query()->value('error'))->toContain('in-memory');
    $this->postJson("/api/super-admin/v1/backups/{$id}/download-link", stepUp($this->admin), $this->headers)->assertStatus(409);
})->skip(fn (): bool => DB::getDriverName() !== 'sqlite', 'Only the in-memory database can\'t be dumped.');

it('builds the board with checks and due tasks, and marks one done for this period', function (): void {
    $board = $this->getJson('/api/super-admin/v1/operations', $this->headers)->assertOk();
    $task = OperationsTask::query()->where('key', 'daily.dashboard')->firstOrFail();

    expect(collect($board->json('data.tasks'))->firstWhere('id', $task->id)['state'])->toBe('due')
        ->and(collect($board->json('data.checks'))->pluck('key')->all())->toContain('scheduler', 'backups');

    $this->postJson("/api/super-admin/v1/operations/tasks/{$task->id}/complete", ['note' => 'All normal'], $this->headers)->assertCreated();
    $after = $this->getJson('/api/super-admin/v1/operations', $this->headers)->json('data.tasks');
    expect(collect($after)->firstWhere('id', $task->id)['state'])->toBe('done');
});

it('shows a task overdue past its time, and counts tasks assigned to someone else only for them', function (): void {
    $this->travelTo(now()->startOfMonth()->addDays(3));
    $other = superAdmin();
    $mine = $this->postJson('/api/super-admin/v1/operations/tasks', ['title' => 'Check the invoices', 'cadence' => 'monthly', 'due_after_hours' => 24, 'assigned_to' => $this->admin->id], $this->headers)->assertCreated()->json('data.id');
    $this->postJson('/api/super-admin/v1/operations/tasks', ['title' => 'Test a restore', 'cadence' => 'monthly', 'assigned_to' => $other->id], $this->headers)->assertCreated();

    expect(collect($this->getJson('/api/super-admin/v1/operations', $this->headers)->json('data.tasks'))->firstWhere('id', $mine)['state'])->toBe('due');

    $this->travel(25)->hours();
    $board = collect($this->getJson('/api/super-admin/v1/operations', $this->headers)->json('data.tasks'));
    $mineSummary = $this->getJson('/api/super-admin/v1/operations/summary', $this->headers)->json('data');
    $otherSummary = $this->getJson('/api/super-admin/v1/operations/summary', superAdminHeaders($other))->json('data');

    expect($board->firstWhere('id', $mine)['state'])->toBe('overdue')
        ->and($mineSummary['overdue'])->toBe(1)
        ->and($otherSummary['overdue'])->toBe(0)
        ->and($mineSummary['due'] - $otherSummary['due'])->toBe(0);
});

it('lets operators add their own task and keeps backups from support', function (): void {
    $this->postJson('/api/super-admin/v1/operations/tasks', ['title' => 'Rotate the Stripe key', 'cadence' => 'monthly'], $this->headers)->assertCreated();

    $this->postJson('/api/super-admin/v1/backups', [], superAdminHeaders(superAdmin(SuperAdminRole::Support)))->assertForbidden();
});

it('marks a task tied to a passing check done on its own, and shows history, summary and backups', function (): void {
    $board = $this->getJson('/api/super-admin/v1/operations', $this->headers)->assertOk();
    $failedJobs = collect($board->json('data.tasks'))->firstWhere('key', 'daily.failed_jobs');
    expect($failedJobs['state'])->toBe('done')->and($failedJobs['done_automatically'])->toBeTrue()
        ->and(collect($board->json('data.checks'))->firstWhere('key', 'audit_chain')['ok'])->toBeTrue();

    $task = OperationsTask::query()->where('key', 'weekly.revenue')->firstOrFail();
    $this->postJson("/api/super-admin/v1/operations/tasks/{$task->id}/complete", ['note' => 'All fine'], $this->headers)->assertSuccessful();
    $this->getJson('/api/super-admin/v1/operations/history', $this->headers)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.task.key', 'weekly.revenue');
    $this->getJson('/api/super-admin/v1/operations/summary', $this->headers)->assertOk()->assertJsonStructure(['data' => ['due', 'done', 'snoozed', 'failing_checks']]);
    $this->getJson('/api/super-admin/v1/operations/tasks', $this->headers)->assertOk();
    $this->patchJson("/api/super-admin/v1/operations/tasks/{$task->id}", ['check' => 'not_a_check'], $this->headers)->assertUnprocessable();

    Backup::query()->create(['status' => 'completed', 'disk' => 'local', 'size_bytes' => 2048, 'finished_at' => now()->subHour()]);
    $this->getJson('/api/super-admin/v1/backups/summary', $this->headers)->assertOk()->assertJsonPath('data.total_size_bytes', 2048)->assertJsonPath('data.completed_last_30_days', 1);
});

it('reminds the operators each morning of the checklist items that need attention', function (): void {
    Notification::fake();
    config(['super_admin_alerts.recipients.mail' => ['ops@example.com']]);

    $this->artisan('super-admin:operations-digest')->assertSuccessful();

    Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $alert): bool => $alert->event === 'operations_digest' && str_contains($alert->summary, 'checklist items need attention'));
});

it('seeds the full checklist with links to panel pages, and the sync command adds only what is missing', function (): void {
    $this->artisan('super-admin:operations-sync')->expectsOutputToContain('Added 32 operations tasks.')->assertSuccessful();
    OperationsTask::query()->where('key', 'weekly.margins')->update(['title' => 'Margins, our way']);
    OperationsTask::query()->where('key', 'monthly.updates')->delete();

    $this->artisan('super-admin:operations-sync')->expectsOutputToContain('Added 1 operations tasks.')->assertSuccessful();

    expect(OperationsTask::query()->where('key', 'weekly.margins')->value('title'))->toBe('Margins, our way');
    $this->getJson('/api/super-admin/v1/operations', $this->headers)->assertOk()
        ->assertJsonPath('data.tasks.0.target', 'admin-team');
});

it('runs a backup started from the panel on the queue, and refuses a second while it waits', function (): void {
    Queue::fake();

    $id = $this->postJson('/api/super-admin/v1/backups', [], $this->headers)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

    Queue::assertPushed(RunBackupJob::class, fn (RunBackupJob $job): bool => $job->backupId === $id);
    $this->postJson('/api/super-admin/v1/backups', [], $this->headers)->assertConflict();
});
