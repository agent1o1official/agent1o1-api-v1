<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Services\Admin\Auth\DashboardAccess;
use App\Services\Admin\Auth\LocalDevelopmentRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;

uses(RefreshDatabase::class);

it('opens the dashboards only from allowed networks, or on a developer machine', function (): void {
    $access = resolve(DashboardAccess::class);
    $request = Request::create('https://panel.example.com/horizon', server: ['REMOTE_ADDR' => '203.0.113.9']);

    config()->set('super_admin_security.dashboard_ips', []);
    expect($access->allows($request))->toBeFalse();

    config()->set('super_admin_security.dashboard_ips', ['203.0.113.0/24']);
    expect($access->allows($request))->toBeTrue()
        ->and($access->allows(Request::create('https://panel.example.com/horizon', server: ['REMOTE_ADDR' => '198.51.100.1'])))->toBeFalse()
        ->and(resolve(LocalDevelopmentRequest::class)->isDevelopmentHost('agent1o1-api.test'))->toBeTrue()
        ->and(resolve(LocalDevelopmentRequest::class)->isDevelopmentHost('api.agent1o1.io'))->toBeFalse();
});

it('fails the preflight until the panel is ready, and prints the audit log', function (): void {
    $admin = superAdmin(SuperAdminRole::Owner);
    $this->postJson('/api/super-admin/v1/operations/tasks', ['title' => 'Check the logs', 'cadence' => 'weekly'], superAdminHeaders($admin))->assertCreated();

    $this->artisan('super-admin:preflight')->expectsOutputToContain('There is more than one owner')->assertFailed();
    $this->artisan('super-admin:audit-log', ['--action' => 'operations'])->expectsOutputToContain('operations.task.created')->assertSuccessful();
});
