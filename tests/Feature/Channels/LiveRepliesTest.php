<?php

declare(strict_types=1);

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\EditsMessages;
use App\Contracts\Channels\StreamsMessages;
use App\Jobs\Channels\ShowLiveReplyJob;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Models\Workspaces\Workspace;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\LiveReplies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    $this->driver = Mockery::mock(ChannelDriver::class, EditsMessages::class, StreamsMessages::class);
    $driver = $this->driver;
    resolve(ChannelManager::class)->extend('telegram', static fn (): ChannelDriver => $driver);
    $workspace = Workspace::factory()->create();
    $account = ChannelAccount::query()->create(['workspace_id' => $workspace->id, 'kind' => 'telegram', 'name' => 'Bot', 'external_id' => 'bot', 'credentials' => ['token' => 'abc'], 'webhook_secret' => str_repeat('w', 64)]);
    $this->conversation = ChannelConversation::query()->create(['workspace_id' => $workspace->id, 'account_id' => $account->id, 'thread_key' => 'chat-1', 'context' => []]);
});

it('shows nothing from a preview that was queued before its reply was cancelled', function (): void {
    Queue::fake();
    $live = resolve(LiveReplies::class);
    $live->append($this->conversation, 'agent:t1', str_repeat('Working on it. ', 40));
    Queue::assertPushed(ShowLiveReplyJob::class);

    $this->driver->shouldReceive('startStream', 'send', 'edit', 'appendStream', 'stopStream')->never();
    $live->cancel($this->conversation, 'agent:t1');
    new ShowLiveReplyJob($this->conversation->id, 'agent:t1')->handle($live);
});

it('ends an open stream once when its reply is cancelled', function (): void {
    $live = resolve(LiveReplies::class);
    Cache::put('live-reply:agent:t2:message', 'stream-1', 60);
    Cache::put('live-reply:agent:t2:streamed', 'So far', 60);

    $this->driver->shouldReceive('stopStream')->once()->with(Mockery::type(ChannelConversation::class), 'stream-1');
    $live->cancel($this->conversation, 'agent:t2');
    $live->cancel($this->conversation, 'agent:t2');
});
