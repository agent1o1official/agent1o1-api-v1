<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Actions\Notifications\SendNotification;
use App\Enums\Channels\ChannelAccountStatus;
use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Models\Workspaces\Workspace;
use App\Notifications\Channels\ChannelPaused;
use App\Notifications\Channels\ChannelResumed;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Tell every workspace with a working account on a channel that it was paused, or is back. */
#[Timeout(600)]
#[Tries(1)]
final class TellChannelUsersJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public ChannelKind $kind, public bool $paused, public ?string $message)
    {
        $this->onConnection(config()->string('queue.long_running_connection'));
    }

    /** Tell them. */
    public function handle(SendNotification $send): void
    {
        $using = ChannelAccount::query()->where('kind', $this->kind)->where('status', ChannelAccountStatus::Active)->select('workspace_id');

        foreach (Workspace::query()->whereIn('id', $using)->lazyById(100) as $workspace) {
            $send->handle($workspace->ownersAndAdmins(), $this->paused ? new ChannelPaused($this->kind, $this->message, $workspace->id) : new ChannelResumed($this->kind, $workspace->id));
        }
    }
}
