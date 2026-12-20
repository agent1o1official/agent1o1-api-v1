<?php

declare(strict_types=1);

use App\Actions\Billing\NotifyCreditUsage;
use App\Enums\Admin\AlertSeverity;
use App\Enums\Admin\AlertStatus;
use App\Enums\Admin\SuperAdminRole;
use App\Models\Admin\AlertEvent;
use App\Models\Admin\AlertRule;
use App\Models\Admin\Backup;
use App\Models\Ai\AiCallEvent;
use App\Models\Ai\AiProviderPause;
use App\Models\Ai\ModelUsageDaily;
use App\Models\Billing\Subscription;
use App\Models\Billing\UsagePeriod;
use App\Models\Billing\WebhookFailure;
use App\Models\Workspaces\Workspace;
use App\Notifications\Admin\SecurityAlert;
use App\Services\Admin\Alerts\AlertDelivery;
use App\Services\Admin\Alerts\AlertRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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

it('alerts when a busy provider route misses its targets, but not a quiet one', function (): void {
    $call = ['feature' => 'orb', 'kind' => 'text', 'provider' => 'openai', 'model' => 'gpt', 'latency_ms' => 900, 'provider_cost_usd' => 0, 'price_status' => 'verified'];
    collect(range(1, 25))->each(fn (int $i): AiCallEvent => AiCallEvent::query()->create([...$call, 'occurred_at' => now()->subMinutes(5), 'status' => $i <= 5 ? 'failed' : 'ok']));
    collect(range(1, 3))->each(fn (): AiCallEvent => AiCallEvent::query()->create([...$call, 'model' => 'quiet', 'occurred_at' => now()->subMinutes(5), 'status' => 'failed']));

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    expect(AlertEvent::query()->where('fingerprint', 'openai/gpt')->value('title'))->toContain('success_rate')
        ->and(AlertEvent::query()->where('fingerprint', 'openai/quiet')->exists())->toBeFalse();
    $this->getJson('/api/super-admin/v1/intelligence/live', superAdminHeaders(superAdmin(SuperAdminRole::Owner)))->assertOk()
        ->assertJsonPath('data.slo.success_rate', 0.98)->assertJsonPath('data.routes.0.breaches', ['success_rate']);
});

it('records but stays quiet while a rule is snoozed, and can be switched off', function (): void {
    $this->getJson('/api/super-admin/v1/alerts/rules', $this->headers)->assertOk();
    $rule = AlertRule::query()->where('key', 'provider_paused')->firstOrFail();
    $this->patchJson("/api/super-admin/v1/alerts/rules/{$rule->id}", ['snoozed_until' => now()->addHour()->toIso8601String()], $this->headers)->assertOk();
    $this->patchJson("/api/super-admin/v1/alerts/rules/{$rule->id}", ['config' => ['max_size' => 5]], $this->headers)->assertJsonValidationErrors('config.max_size');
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

it('records a failed payment event, alerts on it, and replays a Razorpay one from its stored payload', function (): void {
    $failure = WebhookFailure::query()->create(['gateway' => 'razorpay', 'event_id' => 'evt_rzp_1', 'type' => 'payment.captured', 'payload' => ['event' => 'payment.captured', 'payload' => []], 'error' => 'boom', 'attempts' => 3, 'first_failed_at' => now(), 'last_failed_at' => now()]);

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    expect(AlertEvent::query()->where('fingerprint', 'razorpay:evt_rzp_1')->value('severity'))->toBe(AlertSeverity::Critical);

    $finance = superAdmin(SuperAdminRole::Finance);
    $this->getJson('/api/super-admin/v1/billing/webhooks/failures', superAdminHeaders($finance))->assertOk()->assertJsonPath('data.total', 1);
    $this->postJson('/api/super-admin/v1/billing/webhooks/evt_rzp_1/replay', stepUp($finance, ['gateway' => 'razorpay']), superAdminHeaders($finance))->assertOk();

    expect($failure->refresh()->resolved_at)->not->toBeNull();
});

it('sends many notices as one digest, escalates an old unacknowledged one, and stays quiet in quiet hours', function (): void {
    foreach (['openai', 'groq', 'mistral', 'xai'] as $provider) {
        AiProviderPause::query()->create(['provider' => $provider, 'reason' => 'Outage', 'paused_at' => now()]);
    }

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 1);

    $event = AlertEvent::query()->where('fingerprint', 'provider:openai')->firstOrFail();
    $event->update(['first_fired_at' => now()->subHours(3), 'last_notified_at' => now()->subHours(3)]);
    AlertRule::query()->where('key', 'provider_paused')->update(['cooldown_minutes' => 10080]);
    config(['super_admin_alerts.engine.quiet_hours' => ['enabled' => true, 'start' => '00:00', 'end' => '23:59', 'timezone' => 'UTC']]);

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    expect($event->refresh()->getAttribute('escalated_at'))->not->toBeNull();
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 2);
});

it('reports a free workspace whose model spend spikes and pauses it for the day', function (): void {
    $workspace = Workspace::factory()->create();
    ModelUsageDaily::query()->create(['date' => now()->toDateString(), 'workspace_id' => $workspace->id, 'provider' => 'openai', 'model' => 'gpt-x', 'calls' => 400, 'provider_cost_usd' => 40]);

    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    expect(AlertEvent::query()->where('fingerprint', 'workspace_spend_spike:'.$workspace->id)->exists())->toBeTrue()
        ->and(Cache::has("spend-controls:throttle:{$workspace->id}"))->toBeTrue();
});

it('tries a rule with other thresholds without recording, sending, saving or pausing anything', function (): void {
    Notification::fake();
    resolve(AlertRules::class)->sync();
    $headers = superAdminHeaders(superAdmin());
    Subscription::factory()->for(Workspace::factory()->create())->create(['status' => 'past_due']);
    $rule = AlertRule::query()->where('key', 'payment_failures')->sole();

    $this->postJson("/api/super-admin/v1/alerts/rules/{$rule->id}/dry-run", [], $headers)->assertOk()->assertJsonPath('data.would_fire', false);
    $this->postJson("/api/super-admin/v1/alerts/rules/{$rule->id}/dry-run", ['config' => ['min_past_due' => 1]], $headers)->assertOk()->assertJsonPath('data.would_fire', true)->assertJsonPath('data.findings.0.already_open', false);

    $workspace = Workspace::factory()->create();
    $spike = AlertRule::query()->where('key', 'workspace_spend_spike')->sole();
    ModelUsageDaily::query()->create(['date' => today(), 'workspace_id' => $workspace->id, 'provider' => 'anthropic', 'model' => 'm', 'calls' => 1, 'provider_cost_usd' => 9999]);
    $this->postJson("/api/super-admin/v1/alerts/rules/{$spike->id}/dry-run", [], $headers)->assertOk()->assertJsonPath('data.would_fire', true);

    expect(Cache::has("spend-controls:throttle:{$workspace->id}"))->toBeFalse()
        ->and(AlertEvent::query()->count())->toBe(0)
        ->and($rule->refresh()->config['min_past_due'])->toBe(5);
    Notification::assertNothingSent();
});

it('also posts an alert to Discord and a signed webhook, hiding secrets, and still mails when one of them is down', function (): void {
    config(['super_admin_alerts.recipients.discord' => 'https://discord.test/hook', 'super_admin_alerts.recipients.webhook' => 'https://ops.test/alerts', 'super_admin_alerts.recipients.webhook_secret' => 'shh']);
    Http::fake(['discord.test/*' => Http::response(status: 500), 'ops.test/*' => Http::response()]);

    expect(resolve(AlertDelivery::class)->send('test', 'Test alert @everyone', ['rule' => 'provider_paused', 'api_key' => 'sk-live-123'], 'CRITICAL'))->toBeTrue();

    Notification::assertSentOnDemandTimes(SecurityAlert::class, 1);
    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://discord.test/hook' && $request['allowed_mentions'] === ['parse' => []] && $request['embeds'][0]['color'] === 0xE11D48);
    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://ops.test/alerts'
        && $request->header('X-Admin-Alert-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), 'shh')
        && $request['context']['Api key'] === '[redacted]' && $request['severity'] === 'critical');
    expect(Http::recorded()->map(fn (array $pair): string => $pair[0]->body())->implode(''))->not->toContain('sk-live-123');
});

it('sums up open alerts, how fast they are acknowledged and the noisiest rules, and shows one', function (): void {
    $this->freezeSecond();
    AiProviderPause::query()->create(['provider' => 'openai', 'reason' => 'Outage', 'paused_at' => now()]);
    AiProviderPause::query()->create(['provider' => 'groq', 'reason' => 'Outage', 'paused_at' => now()]);
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    $event = AlertEvent::query()->where('fingerprint', 'provider:openai')->firstOrFail();
    $this->travel(2)->minutes();
    $this->patchJson("/api/super-admin/v1/alerts/events/{$event->id}", ['status' => 'acknowledged'], $this->headers)->assertOk();

    $this->getJson('/api/super-admin/v1/alerts/summary?days=7', $this->headers)->assertOk()
        ->assertJsonPath('data.open.total', 2)->assertJsonPath('data.open.unacknowledged', 1)
        ->assertJsonPath('data.mean_seconds_to_acknowledge', 120)
        ->assertJsonPath('data.noisiest_rules.0.rule', 'provider_paused')->assertJsonPath('data.noisiest_rules.0.fires', 4);
    $this->getJson("/api/super-admin/v1/alerts/events/{$event->id}", $this->headers)->assertOk()->assertJsonPath('data.status', 'acknowledged')->assertJsonPath('data.rule.key', 'provider_paused');
});

it('sums up the open alerts each morning, and says nothing when none is open', function (): void {
    $this->artisan('super-admin:alerts-digest')->assertSuccessful();
    Notification::assertNothingSent();

    AiProviderPause::query()->create(['provider' => 'openai', 'reason' => 'Outage', 'paused_at' => now()]);
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    Notification::fake();
    $this->artisan('super-admin:alerts-digest')->assertSuccessful();

    Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $alert): bool => $alert->event === 'alerts_digest' && str_contains($alert->summary, '1 alerts still open'));
});

it('warns when backups are on but none finished lately, the newest failed, or they take too much room', function (): void {
    config(['backups.enabled' => false]);
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();
    expect(AlertEvent::query()->where('fingerprint', 'like', 'backups:%')->count())->toBe(0);

    config(['backups.enabled' => true]);
    Backup::query()->create(['status' => 'completed', 'disk' => 'backups', 'path' => 'a.zip', 'size_bytes' => 60_000 * 1_048_576, 'started_at' => now()->subDays(3), 'finished_at' => now()->subDays(3)]);
    Backup::query()->create(['status' => 'failed', 'disk' => 'backups', 'path' => 'b.zip', 'error' => 'Disk full', 'started_at' => now()->subHour()]);
    $this->artisan('super-admin:alerts-evaluate')->assertSuccessful();

    expect(AlertEvent::query()->where('fingerprint', 'like', 'backups:%')->orderBy('fingerprint')->pluck('fingerprint')->all())->toBe(['backups:failed', 'backups:stale', 'backups:storage']);
});

it('sends a test alert where alerts go, and fails when they go nowhere', function (): void {
    $this->artisan('super-admin:alert-test', ['severity' => 'loud'])->assertFailed();
    $this->artisan('super-admin:alert-test', ['severity' => 'critical'])->expectsOutputToContain('Test alert sent to: mail.')->assertSuccessful();
    Notification::assertSentOnDemand(SecurityAlert::class, fn (SecurityAlert $alert): bool => $alert->event === 'alert_test');

    config(['super_admin_alerts.recipients.mail' => []]);
    $this->artisan('super-admin:alert-test')->assertFailed();
});

it('alerts the operators once a workspace uses most of its credits, and not below the share', function (): void {
    config(['super_admin_alerts.usage_threshold_percent' => 90]);
    $workspace = Workspace::factory()->create();
    $period = UsagePeriod::query()->create(['workspace_id' => $workspace->id, 'starts_at' => now()->startOfMonth(), 'ends_at' => now()->endOfMonth(), 'credits_used' => 80, 'credits_limit' => 100]);

    resolve(NotifyCreditUsage::class)->handle($workspace, $period);
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 0);

    $period->update(['credits_used' => 95]);
    resolve(NotifyCreditUsage::class)->handle($workspace, $period->refresh());
    Notification::assertSentOnDemandTimes(SecurityAlert::class, 1);
});
