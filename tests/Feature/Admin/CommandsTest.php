<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates a super admin from the command line with an expired password', function (): void {
    $this->artisan('super-admin:create', ['email' => 'Ops@Example.com', '--role' => 'operator'])->assertSuccessful();

    $admin = SuperAdmin::query()->where('email', 'ops@example.com')->firstOrFail();
    expect($admin->role)->toBe(SuperAdminRole::Operator)->and($admin->passwordExpired())->toBeTrue();

    $this->artisan('super-admin:create', ['email' => 'ops@example.com'])->assertFailed();
});

it('locks everyone out and verifies the audit log', function (): void {
    $admin = superAdmin();
    superAdminHeaders($admin);

    $this->artisan('super-admin:lockdown', ['--reason' => 'Suspected leak'])->assertSuccessful();
    expect(SuperAdminToken::query()->whereNull('revoked_at')->count())->toBe(0);

    $this->artisan('super-admin:audit-verify')->assertSuccessful();
    $this->artisan('super-admin:audit-verify', ['--expect-hash' => str_repeat('0', 64)])->assertFailed();
});

it('refuses to run while the panel is off', function (): void {
    config(['super_admin.enabled' => false]);

    $this->artisan('super-admin:create', ['email' => 'a@example.com'])->assertFailed();
});
