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
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/** Send a campaign to its pending recipients, a batch at a time within the daily limit and per-second rate, queueing itself again until none are left. */
#[Timeout(80)]
final class SendBroadcastJob implements ShouldQueue
{
    use Queueable;

    private const int BATCH = 200;

    private const int PACE_SECONDS = 10;

    /** Create a new job instance. */
    public function __construct(public readonly string $campaignId)
    {
        $lane = config('queue.lanes.broadcasts');
        $this->onQueue(is_string($lane) ? $lane : null);
    }

    /** Get the cache key that holds a campaign stopped at the daily limit until the next day. */
    public static function heldKey(string $campaignId): string
    {
        return "broadcasts:held:{$campaignId}";
    }

    /** Execute the job. */
    public function handle(): void
    {
        $campaign = BroadcastCampaign::query()->find($this->campaignId);

        if (! $campaign instanceof BroadcastCampaign || $campaign->status !== 'sending') {
            return;
        }

        $room = $this->roomToday();

        if ($room === 0) {
            Cache::put(self::heldKey($campaign->id), now()->addDay()->startOfDay()->getTimestamp(), now()->addDays(2));

            return;
        }

        if (! $this->takePaceSlot()) {
            dispatch(new self($campaign->id))->delay(now()->addSeconds(self::PACE_SECONDS));

            return;
        }

        $batch = BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'pending')->limit(min($this->batchSize(), $room))->get();

        foreach ($batch as $recipient) {
            if (BroadcastRecipient::query()->whereKey($recipient->id)->where('status', 'pending')->update(['status' => 'sending']) === 0) {
                continue;
            }

            $user = User::query()->whereKey(Cast::string($recipient->getAttribute('user_id')))->first();

            $message = new BroadcastMessage($campaign);

            if (! $user instanceof User || $message->via($user) === []) {
                $recipient->update(['status' => 'skipped']);
                $campaign->increment('skipped_count');

                continue;
            }

            try {
                $user->notify($message);
                $recipient->update(['status' => 'sent', 'sent_at' => now()]);
                $campaign->increment('sent_count');
            } catch (Throwable $e) {
                $recipient->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 500, '')]);
                $campaign->increment('failed_count');
            }
        }

        if (BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'pending')->exists()) {
            dispatch(new self($campaign->id))->delay(config()->integer('super_admin_security.limits.broadcast_per_second') > 0 ? now()->addSeconds(self::PACE_SECONDS) : null);

            return;
        }

        $campaign->update(['status' => 'sent', 'finished_at' => now()]);
    }

    /** Claim the platform's sending slot while a per-second rate is set, so campaigns sending at once share that rate instead of each using all of it. */
    private function takePaceSlot(): bool
    {
        return config()->integer('super_admin_security.limits.broadcast_per_second') <= 0 || Cache::add('broadcasts:pace', $this->campaignId, self::PACE_SECONDS);
    }

    /** Get how many may go in one batch: a fixed number, or what the per-second rate allows between batches. */
    private function batchSize(): int
    {
        $perSecond = config()->integer('super_admin_security.limits.broadcast_per_second');

        return $perSecond > 0 ? max(1, min(self::BATCH, $perSecond * self::PACE_SECONDS)) : self::BATCH;
    }

    /** Get how many more campaign messages may go out today across every campaign. */
    private function roomToday(): int
    {
        $daily = config()->integer('super_admin_security.limits.broadcast_daily_limit');

        return $daily > 0 ? max(0, $daily - BroadcastRecipient::query()->where('sent_at', '>=', today())->count()) : PHP_INT_MAX;
    }
}
