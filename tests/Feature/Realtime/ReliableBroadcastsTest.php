<?php

declare(strict_types=1);

use App\Enums\Runs\RunStatus;
use App\Events\Orb\BrandChanged;
use App\Events\Runs\RunStateChanged;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use App\Services\Realtime\PayloadSize;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('keeps going when Reverb refuses a live event sent straight away', function (): void {
    Broadcast::extend('refusing', fn (): Broadcaster => new class extends Broadcaster
    {
        public function auth($request): mixed
        {
            return null;
        }

        public function validAuthenticationResponse($request, $result): mixed
        {
            return null;
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            throw new BroadcastException('Reverb is down.');
        }
    });
    config()->set('broadcasting.connections.refusing', ['driver' => 'refusing']);
    config()->set('broadcasting.default', 'refusing');

    expect(fn () => event(new BrandChanged))->not->toThrow(BroadcastException::class);
});

it('retries queued live events after the change commits, stamped with when it happened', function (): void {
    Queue::fake();
    $run = new Run()->forceFill(['id' => (string) Str::uuid7(), 'workspace_id' => (string) Str::uuid7(), 'status' => RunStatus::Running]);

    event(new RunStateChanged($run));

    Queue::assertPushed(BroadcastEvent::class, fn (BroadcastEvent $job): bool => $job->tries === 3 && $job->afterCommit === true && is_int($job->event->broadcastWith()['emitted_at']));
});

it('skips a run state a newer one replaced before it was sent, but always sends a final one', function (): void {
    $run = new Run()->forceFill(['id' => (string) Str::uuid7(), 'workspace_id' => (string) Str::uuid7(), 'status' => RunStatus::Running]);

    $running = new RunStateChanged($run);
    $running->emittedAt -= 5;
    $completed = new RunStateChanged($run->forceFill(['status' => RunStatus::Completed]));
    $completed->emittedAt -= 10;

    expect($running->broadcastOn())->toBe([])
        ->and($completed->broadcastOn())->toHaveCount(2)
        ->and(new RunStateChanged($run->forceFill(['status' => RunStatus::Running]))->broadcastOn())->toHaveCount(2);
});

it('cuts the longest text in a payload until it fits Reverb', function (): void {
    $payload = PayloadSize::fit(['id' => 'r1', 'error' => str_repeat('é', 20000), 'nested' => ['note' => 'short']]);

    expect(PayloadSize::of($payload))->toBeLessThanOrEqual(PayloadSize::MAX_BYTES)
        ->and($payload['id'])->toBe('r1')
        ->and($payload['nested'])->toBe(['note' => 'short'])
        ->and($payload['error'])->toEndWith('…');
});

it('lets members who can view workflows join a workflow\'s presence channel as who they are', function (): void {
    $workspace = Workspace::factory()->create();
    $workflow = Workflow::query()->create(['workspace_id' => $workspace->id, 'name' => 'Digest', 'slug' => 'digest-'.Str::random(4)]);
    $join = Broadcast::driver()->getChannels()->get('workspaces.{workspace}.workflows.{workflow}');

    expect($join($workspace->owner, $workspace->id, $workflow->id))->toMatchArray(['id' => $workspace->owner->id, 'name' => $workspace->owner->name])
        ->and($join(User::factory()->create(), $workspace->id, $workflow->id))->toBeFalse()
        ->and($join($workspace->owner, $workspace->id, (string) Str::uuid7()))->toBeFalse();
});
