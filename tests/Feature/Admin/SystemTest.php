<?php

declare(strict_types=1);

use App\Enums\Admin\SuperAdminRole;
use App\Enums\Notifications\DeliveryStatus;
use App\Enums\Runs\RunStatus;
use App\Jobs\Admin\SendBroadcastJob;
use App\Jobs\Channels\SendChannelMessageJob;
use App\Jobs\Runtime\RunTurnJob;
use App\Models\Admin\ScheduledCommandRun;
use App\Models\Admin\SystemHealthSnapshot;
use App\Models\Notifications\MailDelivery;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use App\Services\Admin\System\Checks\ReverbCheck;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

const SYSTEM_API = '/api/super-admin/v1/system';

beforeEach(function (): void {
    $this->admin = superAdmin(SuperAdminRole::Operator);
    $this->headers = superAdminHeaders($this->admin);
});

it('runs the health checks and keeps a snapshot', function (): void {
    ScheduledCommandRun::query()->create(['command' => 'triggers:run-due', 'started_at' => now()]);

    $this->getJson(SYSTEM_API.'/health', $this->headers)->assertOk()
        ->assertJsonPath('data.checks.database.status', 'healthy')->assertJsonPath('data.checks.scheduler.status', 'healthy');

    $this->artisan('super-admin:health-snapshot')->assertSuccessful();
    expect(SystemHealthSnapshot::query()->count())->toBe(1);
    $this->getJson(SYSTEM_API.'/health/history', $this->headers)->assertOk()->assertJsonCount(1, 'data');
});

it('names a scheduled command that missed its time, and skips Horizon, Redis and Reverb where they are not used', function (): void {
    ScheduledCommandRun::query()->create(['command' => 'super-admin:health-snapshot', 'started_at' => now()->subMinutes(20)]);
    ScheduledCommandRun::query()->create(['command' => 'triggers:run-due', 'started_at' => now()]);

    $this->getJson(SYSTEM_API.'/health', $this->headers)->assertOk()
        ->assertJsonPath('data.checks.scheduler.status', 'degraded')
        ->assertJsonPath('data.checks.horizon.status', 'skipped')
        ->assertJsonPath('data.checks.redis.status', 'skipped')
        ->assertJsonPath('data.checks.reverb.status', 'skipped')
        ->assertJsonPath('data.checks.queues.details.longest_wait_seconds', 0);
    expect($this->getJson(SYSTEM_API.'/health', $this->headers)->json('data.checks.scheduler.details.overdue'))->toContain('super-admin:health-snapshot');
    $this->getJson(SYSTEM_API.'/scheduler', $this->headers)->assertJsonFragment(['command' => 'super-admin:health-snapshot', 'overdue' => true]);
});

it('checks Reverb through its own internal up endpoint', function (): void {
    config()->set('broadcasting.default', 'reverb');
    config()->set('reverb.servers.reverb.health_url', 'http://reverb.internal:8000/up');
    Http::fake(['reverb.internal:8000/up' => Http::sequence()->push(['health' => 'OK'])->push('Bad gateway', 502)->pushFailedConnection('Connection refused')]);

    expect(resolve(ReverbCheck::class)->run())->toMatchArray(['status' => 'healthy', 'details' => ['url' => 'http://reverb.internal:8000/up', 'status' => 200]])
        ->and(resolve(ReverbCheck::class)->run())->toMatchArray(['status' => 'down', 'details' => ['url' => 'http://reverb.internal:8000/up', 'status' => 502]])
        ->and(resolve(ReverbCheck::class)->run()['status'])->toBe('down');
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET' && $request->url() === 'http://reverb.internal:8000/up');
});

it('reports a run stuck for hours', function (): void {
    Run::query()->create(['workspace_id' => Workspace::factory()->create()->id, 'runnable_type' => 'workflow', 'runnable_id' => (string) Str::uuid7(), 'status' => RunStatus::Running, 'started_at' => now()->subHours(3)]);

    $this->getJson(SYSTEM_API.'/stuck', $this->headers)->assertOk()->assertJsonPath('data.groups.runs.count', 1);
});

it('shows a failed job with secrets hidden and forgets it', function (): void {
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'redis', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\SendThing', 'data' => ['api_key' => 'sk-live-123']]), 'exception' => "RuntimeException: boom\n#0 trace", 'failed_at' => now()]);

    $this->getJson(SYSTEM_API.'/failed-jobs', $this->headers)->assertOk()->assertJsonPath('data.data.0.job', 'App\\Jobs\\SendThing');
    $this->getJson(SYSTEM_API."/failed-jobs/{$uuid}", $this->headers)->assertOk()->assertJsonPath('data.payload.data.api_key', '[hidden]');
    $this->deleteJson(SYSTEM_API."/failed-jobs/{$uuid}", ['reason' => 'Known bad payload, dropped'], $this->headers)->assertNoContent();

    expect(DB::table('failed_jobs')->count())->toBe(0);
});

it('lists the schedule with how each command last ran', function (): void {
    $this->getJson(SYSTEM_API.'/scheduler', $this->headers)->assertOk()->assertJsonFragment(['command' => 'super-admin:health-snapshot']);
    $this->getJson(SYSTEM_API.'/queues', $this->headers)->assertOk();
});

it('counts notification emails by outcome and lists the failed ones, masked', function (): void {
    MailDelivery::query()->create(['notification_id' => (string) Str::uuid(), 'event_key' => 'verify_email', 'recipient' => 's***@example.com', 'status' => DeliveryStatus::Delivered]);
    MailDelivery::query()->create(['notification_id' => (string) Str::uuid(), 'event_key' => 'reset_password', 'recipient' => 'a***@example.com', 'status' => DeliveryStatus::Failed, 'attempts' => 3, 'error' => 'Connection refused.']);
    $this->travel(-3)->days(fn (): MailDelivery => MailDelivery::query()->create(['notification_id' => (string) Str::uuid(), 'event_key' => 'verify_email', 'recipient' => 'o***@example.com', 'status' => DeliveryStatus::Failed]));

    $response = $this->getJson(SYSTEM_API.'/notifications?hours=24', $this->headers);

    $response->assertOk()
        ->assertJsonPath('data.emails.delivered', 1)
        ->assertJsonPath('data.emails.failed', 1)
        ->assertJsonCount(1, 'data.failed_emails')
        ->assertJsonPath('data.failed_emails.0.event_key', 'reset_password')
        ->assertJsonPath('data.failed_emails.0.recipient', 'a***@example.com')
        ->assertJsonPath('data.failed_emails.0.attempts', 3);
});

it('pings the health check address every minute only when one is set', function (): void {
    $heartbeat = collect(resolve(Schedule::class)->events())->first(fn (Event $event): bool => $event->description === 'scheduler-heartbeat');

    expect($heartbeat?->expression)->toBe('* * * * *')
        ->and($heartbeat?->filtersPass(app()))->toBeFalse();

    config()->set('services.healthchecks.scheduler_url', 'https://hc-ping.test/abc');

    expect($heartbeat?->filtersPass(app()))->toBeTrue();
});

it('puts busy jobs on their own queues under Horizon and keeps the default queue otherwise', function (): void {
    config()->set('queue.lanes', []);
    expect(new SendChannelMessageJob('m1')->queue)->toBeNull();

    config()->set('queue.lanes', ['channels' => 'channels', 'triggers' => 'triggers', 'broadcasts' => 'broadcasts', 'campaigns' => 'campaigns', 'ai' => 'ai']);
    expect(new SendChannelMessageJob('m1')->queue)->toBe('channels')
        ->and(new SendBroadcastJob('c1')->queue)->toBe('campaigns')
        ->and(new RunTurnJob('t1')->queue)->toBe('ai')
        ->and(collect(config('horizon.defaults'))->pluck('queue')->flatten()->all())->toContain('channels', 'triggers', 'broadcasts', 'campaigns', 'ai');
});

it('retries failed jobs in bulk by job class, when they failed and text in the error', function (): void {
    Queue::fake();
    $failed = fn (string $job, string $error, CarbonInterface $at): string => tap((string) Str::uuid(), fn (string $uuid) => DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'redis', 'queue' => 'default', 'payload' => json_encode(['displayName' => $job, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => []]), 'exception' => $error, 'failed_at' => $at]));
    $match = $failed('App\\Jobs\\SendThing', 'Timeout talking to Slack', now()->subHour());
    $otherClass = $failed('App\\Jobs\\OtherThing', 'Timeout talking to Slack', now()->subHour());
    $otherError = $failed('App\\Jobs\\SendThing', 'Bad payload', now()->subHour());
    $tooOld = $failed('App\\Jobs\\SendThing', 'Timeout talking to Slack', now()->subDays(3));

    $this->postJson(SYSTEM_API.'/failed-jobs/retry', ['job' => 'SendThing', 'search' => 'Timeout', 'from' => now()->subDay()->toIso8601String(), 'reason' => 'Slack was down for an hour'], $this->headers)
        ->assertOk()->assertJsonPath('data.retried', 1);

    expect(DB::table('failed_jobs')->pluck('uuid')->sort()->values()->all())->toBe(collect([$otherClass, $otherError, $tooOld])->sort()->values()->all())
        ->and($match)->not->toBeIn(DB::table('failed_jobs')->pluck('uuid')->all());
});
