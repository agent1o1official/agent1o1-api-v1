<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\Backup;
use App\Models\Admin\OperationsTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
});

it('builds the board with checks and due tasks, and marks one done for this period', function (): void {
    $board = $this->getJson('/api/super-admin/v1/operations', $this->headers)->assertOk();
    $task = OperationsTask::query()->where('key', 'daily.dashboard')->firstOrFail();

    expect(collect($board->json('data.tasks'))->firstWhere('id', $task->id)['state'])->toBe('due')
        ->and(collect($board->json('data.checks'))->pluck('key')->all())->toContain('scheduler', 'backups');

    $this->postJson("/api/super-admin/v1/operations/tasks/{$task->id}/complete", ['note' => 'All normal'], $this->headers)->assertCreated();
    $after = $this->getJson('/api/super-admin/v1/operations', $this->headers)->json('data.tasks');
    expect(collect($after)->firstWhere('id', $task->id)['state'])->toBe('done');
});

it('lets operators add their own task and keeps backups from support', function (): void {
    $this->postJson('/api/super-admin/v1/operations/tasks', ['title' => 'Rotate the Stripe key', 'cadence' => 'monthly'], $this->headers)->assertCreated();

    $this->postJson('/api/super-admin/v1/backups', [], superAdminHeaders(superAdmin(SuperAdminRole::Support)))->assertForbidden();
});
