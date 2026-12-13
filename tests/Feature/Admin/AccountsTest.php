<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\SuperAdmin;
use App\Models\Admin\SuperAdminAuditLog;
use App\Models\Admin\SuperAdminToken;
use App\Services\Admin\Audit\AuditChainVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->owner = superAdmin();
    $this->headers = superAdminHeaders($this->owner);
});

it('lets an owner make an account with a one-time password, audited', function (): void {
    $response = $this->postJson('/api/super-admin/v1/accounts', stepUp($this->owner, ['name' => 'Sam', 'email' => 'sam@example.com', 'role' => 'support']), $this->headers)
        ->assertCreated()->assertJsonPath('data.admin.role', 'support')->assertJsonPath('data.admin.password_expired', true);

    expect($response->json('data.temporary_password'))->toBeString()
        ->and(SuperAdminAuditLog::query()->where('action', 'accounts.created')->value('reason'))->toBe('Verified request from the account owner');
});

it('needs a fresh authenticator code and a reason for sensitive changes', function (): void {
    $target = superAdmin(SuperAdminRole::Viewer);

    $this->postJson("/api/super-admin/v1/accounts/{$target->id}/disable", ['reason' => 'Left the company now', 'totp_code' => '000000'], $this->headers)
        ->assertUnprocessable()->assertJsonValidationErrors('totp_code');

    $this->postJson("/api/super-admin/v1/accounts/{$target->id}/disable", stepUp($this->owner), $this->headers)->assertOk();
    expect($target->refresh()->isDisabled())->toBeTrue();
});

it('keeps one active owner and refuses changes to oneself', function (): void {
    $this->postJson("/api/super-admin/v1/accounts/{$this->owner->id}/role", stepUp($this->owner, ['role' => 'viewer']), $this->headers)
        ->assertStatus(409);

    $other = superAdmin();
    $this->postJson("/api/super-admin/v1/accounts/{$other->id}/role", stepUp($this->owner, ['role' => 'viewer']), $this->headers)->assertOk();
    expect(SuperAdminToken::query()->where('super_admin_id', $other->id)->whereNull('revoked_at')->count())->toBe(0);

    $this->artisan('super-admin:set-role', ['email' => $this->owner->email, 'role' => 'viewer'])->assertFailed();
});

it('keeps accounts to owners', function (): void {
    $viewer = superAdmin(SuperAdminRole::Viewer);

    $this->getJson('/api/super-admin/v1/accounts', superAdminHeaders($viewer))->assertForbidden();
    $this->getJson('/api/super-admin/v1/accounts', $this->headers)->assertOk()->assertJsonCount(2, 'data');
});

it('replays a change sent twice with the same Idempotency-Key', function (): void {
    $payload = stepUp($this->owner, ['name' => 'Kim', 'email' => 'kim@example.com', 'role' => 'viewer']);
    $headers = [...$this->headers, 'Idempotency-Key' => 'abc-123'];

    $first = $this->postJson('/api/super-admin/v1/accounts', $payload, $headers)->assertCreated();
    $this->postJson('/api/super-admin/v1/accounts', $payload, $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.admin.id', $first->json('data.admin.id'));

    expect(SuperAdmin::query()->where('email', 'kim@example.com')->count())->toBe(1);
});

it('chains the audit log so a changed or removed entry shows', function (): void {
    foreach (['Ann', 'Bob', 'Cat'] as $name) {
        $this->postJson('/api/super-admin/v1/accounts', stepUp($this->owner, ['name' => $name, 'email' => strtolower($name).'@example.com', 'role' => 'viewer']), $this->headers)->assertCreated();
    }

    $verifier = resolve(AuditChainVerifier::class);
    expect($verifier->verify()['intact'])->toBeTrue();

    $this->getJson('/api/super-admin/v1/audit-log/integrity', $this->headers)->assertOk()->assertJsonPath('data.intact', true);
    $this->getJson('/api/super-admin/v1/audit-log?action=accounts.', $this->headers)->assertOk()->assertJsonCount(3, 'data');

    SuperAdminAuditLog::query()->where('sequence', 2)->update(['reason' => 'tampered']);
    expect($verifier->verify()['break']['reason'] ?? null)->toBe('hash_mismatch');

    SuperAdminAuditLog::query()->where('sequence', 2)->delete();
    expect($verifier->verify()['break']['reason'] ?? null)->toBe('sequence_gap');
});

it('records a fallback audit row for a write that was refused', function (): void {
    $viewer = superAdmin(SuperAdminRole::Viewer);

    $this->postJson('/api/super-admin/v1/accounts', ['name' => 'X'], superAdminHeaders($viewer))->assertForbidden();

    expect(SuperAdminAuditLog::query()->where('super_admin_id', $viewer->id)->exists())->toBeTrue();
});
