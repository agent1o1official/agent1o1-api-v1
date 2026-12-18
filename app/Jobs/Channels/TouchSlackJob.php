<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Enums\Channels\ChannelKind;
use App\Models\Channels\ChannelAccount;
use App\Services\Channels\ChannelManager;
use App\Services\Channels\Drivers\SlackDriver;
use App\Services\Channels\LinkPreviews;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use RuntimeException;

/** Do the small things Slack shows around a chat, off its webhook: link previews, suggested prompts, "thinking" and a title. An install without the permission just goes without. */
#[Timeout(30)]
#[Tries(1)]
final class TouchSlackJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<array-key, mixed>  $event
     */
    public function __construct(public string $accountId, public array $event)
    {
        $lane = config('queue.lanes.channels');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Do them. */
    public function handle(ChannelManager $channels, LinkPreviews $previews): void
    {
        $account = ChannelAccount::query()->with('workspace')->find($this->accountId);
        $driver = $channels->for(ChannelKind::Slack);

        if (! $account instanceof ChannelAccount || ! $driver instanceof SlackDriver) {
            return;
        }

        try {
            match ($this->event['type'] ?? null) {
                'link_shared' => $driver->previewLinks($account, $this->event, $previews),
                'assistant_thread_started' => $driver->greet($account, $this->event),
                default => $driver->showThinking($account, $this->event),
            };
        } catch (RuntimeException $exception) {
            logger()->info('Slack extra skipped', ['account' => $account->id, 'reason' => $exception->getMessage()]);
        }
    }
}
