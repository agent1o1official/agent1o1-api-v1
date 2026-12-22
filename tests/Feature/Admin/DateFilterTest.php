<?php

declare(strict_types=1);

use App\Enums\Runs\RunStatus;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\Audit\AdminAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('includes the whole end day in the super admin date filters', function (string $path): void {
    $this->travelTo('2026-03-10 08:00:00');
    $admin = superAdmin();
    Run::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'runnable_type' => Run::WORKFLOW_RUNNABLE, 'runnable_id' => (string) Str::uuid(), 'status' => RunStatus::Completed]);
    resolve(AdminAudit::class)->record($admin, 'tests.recorded');

    $this->getJson("/api/super-admin/v1/{$path}from=2026-03-10&to=2026-03-10", superAdminHeaders($admin))
        ->assertOk()
        ->assertJsonCount(1, 'data');
})->with([
    'audit log' => 'audit-log?action=tests.&',
    'runs' => 'runs?',
]);
