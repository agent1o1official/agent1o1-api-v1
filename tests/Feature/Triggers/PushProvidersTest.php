<?php

declare(strict_types=1);

use App\Enums\Triggers\ProviderEventStatus;
use App\Enums\Triggers\SubscriptionStatus;
use App\Enums\Triggers\TriggerType;
use App\Jobs\Triggers\PollTriggerJob;
use App\Jobs\Triggers\RenewProviderWatchJob;
use App\Jobs\Triggers\SyncTriggerSubscriptionJob;
use App\Models\Triggers\ProviderEvent;
use App\Models\Triggers\ProviderWatch;
use App\Models\Triggers\Trigger;
use App\Models\Triggers\TriggerSubscription;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\Push\PushSources;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('registers every provider and only opens the doors of the ones switched on', function (): void {
    $sources = resolve(PushSources::class);
    $providers = ['slack', 'gmail', 'outlook', 'google_drive', 'google_calendar', 'google_sheets', 'google_docs', 'google_forms', 'google_youtube', 'github', 'notion', 'linear', 'jira', 'telegram', 'discord', 'twilio', 'typeform', 'mailchimp', 'kit', 'activecampaign', 'resend', 'postmark', 'mailgun', 'trello', 'asana', 'clickup', 'airtable', 'monday', 'pipedrive', 'zoho', 'zoho_desk', 'stripe', 'shopify'];

    foreach ($providers as $provider) {
        expect($sources->source($provider)?->provider())->toBe($provider);
    }

    config()->set('triggers.push.slack.enabled', false);
    $this->postJson('/api/hooks/apps/slack', [])->assertNotFound();
    $this->postJson('/api/hooks/apps/nobody', [])->assertNotFound();
});

it('takes a signed GitHub delivery once and makes the watching trigger poll now', function (): void {
    Queue::fake([PollTriggerJob::class]);
    config()->set('triggers.push.github.enabled', true);
    $workspace = Workspace::factory()->create();
    $trigger = Trigger::query()->create(['workspace_id' => $workspace->id, 'target_type' => 'workflow', 'target_id' => (string) Str::uuid(), 'type' => TriggerType::Polling, 'config' => ['url' => 'https://api.example.com/items']]);
    $watch = ProviderWatch::query()->create(['workspace_id' => $workspace->id, 'provider' => 'github', 'resource_key' => 'acme/app:push', 'external_id' => '42', 'meta' => ['repo' => 'acme/app'], 'status' => SubscriptionStatus::Active]);
    $watch->forceFill(['secret' => 'gh-secret'])->save();
    TriggerSubscription::query()->create(['workspace_id' => $workspace->id, 'trigger_id' => $trigger->id, 'watch_id' => $watch->id, 'provider' => 'github', 'routing_key' => 'acme/app#42', 'status' => SubscriptionStatus::Active]);

    $body = json_encode(['action' => 'opened', 'repository' => ['full_name' => 'Acme/App']]);
    $headers = fn (string $secret): array => ['X-GitHub-Event' => 'push', 'X-GitHub-Delivery' => 'd-1', 'X-GitHub-Hook-ID' => '42', 'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', (string) $body, $secret), 'Content-Type' => 'application/json'];

    $this->call('POST', '/api/hooks/apps/github', [], [], [], $this->transformHeadersToServerVars($headers('wrong')), $body)->assertUnauthorized();
    $this->call('POST', '/api/hooks/apps/github', [], [], [], $this->transformHeadersToServerVars($headers('gh-secret')), $body)->assertOk();
    $this->call('POST', '/api/hooks/apps/github', [], [], [], $this->transformHeadersToServerVars($headers('gh-secret')), $body)->assertOk();

    expect(ProviderEvent::query()->sole()->status)->toBe(ProviderEventStatus::Routed)
        ->and($trigger->subscription()->sole()->last_event_at)->not->toBeNull();
    Queue::assertPushed(PollTriggerJob::class, 1);
});

it('shows subscriptions and watches by provider and status, and queues renewals and re-checks', function (): void {
    Queue::fake();
    $workspace = Workspace::factory()->create();
    $watch = ProviderWatch::query()->create(['workspace_id' => $workspace->id, 'provider' => 'github', 'resource_key' => 'acme/app:push', 'external_id' => '42', 'status' => SubscriptionStatus::Active, 'expires_at' => now()->addHours(3)]);
    $trigger = Trigger::query()->create(['workspace_id' => $workspace->id, 'target_type' => 'workflow', 'target_id' => (string) Str::uuid(), 'type' => TriggerType::Polling, 'config' => ['url' => 'https://api.example.com/items']]);
    TriggerSubscription::query()->create(['workspace_id' => $workspace->id, 'trigger_id' => $trigger->id, 'watch_id' => $watch->id, 'provider' => 'github', 'routing_key' => 'acme/app#42', 'status' => SubscriptionStatus::Failed]);

    $this->artisan('triggers:subscriptions', ['--renew' => true, '--resync' => true])
        ->expectsTable(['Provider', 'Status', 'Count'], [['github', 'failed', 1]])
        ->expectsOutputToContain('Queued 1 renewals.')->expectsOutputToContain('Queued 1 re-checks.')
        ->assertSuccessful();

    Queue::assertPushed(RenewProviderWatchJob::class, fn (RenewProviderWatchJob $job): bool => $job->watchId === $watch->id);
    Queue::assertPushed(SyncTriggerSubscriptionJob::class, fn (SyncTriggerSubscriptionJob $job): bool => $job->triggerId === $trigger->id);
});
