<?php

declare(strict_types=1);

namespace App\Jobs\Admin;

use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\BroadcastRecipient;
use App\Models\Auth\User;
use App\Notifications\Admin\BroadcastMessage;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/** Send a campaign to its pending recipients, a batch at a time, queueing itself again until none are left. */
final class SendBroadcastJob implements ShouldQueue
{
    use Queueable;

    private const int BATCH = 200;

    public function __construct(public readonly string $campaignId) {}

    /** Execute the job. */
    public function handle(): void
    {
        $campaign = BroadcastCampaign::query()->find($this->campaignId);

        if (! $campaign instanceof BroadcastCampaign || $campaign->status !== 'sending') {
            return;
        }

        $batch = BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'pending')->limit(self::BATCH)->get();

        foreach ($batch as $recipient) {
            if (BroadcastRecipient::query()->whereKey($recipient->id)->where('status', 'pending')->update(['status' => 'sending']) === 0) {
                continue;
            }

            $user = User::query()->whereKey(Cast::string($recipient->getAttribute('user_id')))->first();

            try {
                $user?->notify(new BroadcastMessage($campaign));
                $recipient->update(['status' => $user instanceof User ? 'sent' : 'skipped', 'sent_at' => now()]);
                $campaign->increment('sent_count');
            } catch (Throwable $e) {
                $recipient->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, '')]);
                $campaign->increment('failed_count');
            }
        }

        if (BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'pending')->exists()) {
            dispatch(new self($campaign->id));

            return;
        }

        $campaign->update(['status' => 'sent', 'finished_at' => now()]);
    }
}
