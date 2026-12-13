<?php

declare(strict_types=1);

use App\Enums\Admin\AlertStatus;
use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\AlertEvent;
use App\Models\Admin\AlertRule;
use App\Models\Ai\AiProviderPause;
use App\Notifications\Admin\SecurityAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    config(['super_admin_alerts.recipients.mail' => ['ops@example.com']]);
    $this->admin = superAdmin(SuperAdminRole::Operator);
    $this->headers = superAdminHeaders($this->admin);
});

it('opens an event for a problem, mails it once within the cooldown, and resolves it when it stops', function (): void {
    AiProviderPause::query()->create(['provider' => 'openai', 'reason' => 'Outage', 'paused_at' => now()]);

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    $event = AlertEvent::query()->where('fingerprint', 'provider:openai')->firstOrFail();
    expect($event->occurrences)->toBe(2);
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 1);

    AiProviderPause::query()->delete();
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    expect($event->refresh()->status)->toBe(AlertStatus::Resolved);
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 2);
});

it('records but stays quiet while a rule is snoozed, and can be switched off', function (): void {
    $this->getJson('/api/super-admin/v1/alerts/rules', $this->headers)->assertOk();
    $rule = AlertRule::query()->where('key', 'provider_paused')->firstOrFail();
    $this->patchJson("/api/super-admin/v1/alerts/rules/{$rule->id}", ['snoozed_until' => now()->addHour()->toIso8601String()], $this->headers)->assertOk();
    AiProviderPause::query()->create(['provider' => 'anthropic', 'reason' => 'Outage', 'paused_at' => now()]);

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    expect(AlertEvent::query()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('lets someone acknowledge an event and lists the active ones', function (): void {
    AiProviderPause::query()->create(['provider' => 'groq', 'reason' => 'Outage', 'paused_at' => now()]);
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    $event = AlertEvent::query()->firstOrFail();

    $this->getJson('/api/super-admin/v1/alerts/events', $this->headers)->assertOk()->assertJsonPath('data.total', 1);
    $this->patchJson("/api/super-admin/v1/alerts/events/{$event->id}", ['status' => 'acknowledged'], $this->headers)->assertOk()->assertJsonPath('data.status', 'acknowledged');
    $this->patchJson("/api/super-admin/v1/alerts/events/{$event->id}", ['status' => 'resolved'], superAdminHeaders(superAdmin(SuperAdminRole::Finance)))->assertForbidden();
});
