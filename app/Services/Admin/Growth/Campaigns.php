<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Jobs\Admin\SendBroadcastJob;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\BroadcastRecipient;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Models\Notifications\InboxNotification;
use App\Notifications\Admin\BroadcastMessage;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Notifications\Audiences;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The life of a campaign: write it, see who it reaches, try it on yourself, then start or schedule it.
 *
 * Starting needs the count the admin previewed, so the audience can't have
 * grown unseen; it is capped; and each person is claimed as a recipient row
 * before sending, so nobody gets it twice.
 */
final readonly class Campaigns
{
    public function __construct(private Audiences $audiences, private AdminAudit $audit) {}

    /**
     * Count who it reaches, with a few names.
     *
     * @return array{count: int, sample: list<array{id: string, name: string, email: string}>}
     */
    public function preview(BroadcastCampaign $campaign): array
    {
        $query = $this->reach($campaign);

        return ['count' => (clone $query)->count(), 'sample' => array_values($query->limit(5)->get()->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email])->all())];
    }

    /** Send it to the admin's own address only. */
    public function test(SuperAdmin $actor, BroadcastCampaign $campaign): void
    {
        $user = User::query()->where('email', $actor->email)->first();

        if (! $user instanceof User) {
            throw new AdminRefused('A test goes to the member account with your email address, and there is none.', 422);
        }

        $user->notify(new BroadcastMessage($campaign));
        $this->audit->record($actor, 'broadcasts.tested', $campaign);
    }

    /**
     * Start it now, or at its scheduled time.
     *
     * @throws AdminRefused
     */
    public function start(SuperAdmin $actor, BroadcastCampaign $campaign, int $expectedCount, string $reason): BroadcastCampaign
    {
        if ($campaign->status !== 'draft') {
            throw new AdminRefused('Only a draft can be started.', 409);
        }

        $count = $this->reach($campaign)->count();

        if ($count !== $expectedCount) {
            throw new AdminRefused("The audience is now {$count} people, not {$expectedCount}. Preview it again.", 409, ['count' => $count]);
        }

        if ($count > config()->integer('super_admin_security.limits.broadcast_max_recipients', 50000)) {
            throw new AdminRefused('This audience is larger than one campaign may reach.', 422);
        }

        $scheduled = $campaign->scheduled_at !== null && $campaign->scheduled_at->isFuture();
        $campaign->update(['status' => $scheduled ? 'scheduled' : 'sending', 'recipient_count' => $count, 'started_at' => $scheduled ? null : now()]);
        $this->audit->record($actor, 'broadcasts.started', $campaign, null, ['recipients' => $count, 'scheduled_at' => $campaign->scheduled_at?->toIso8601String()], $reason);

        if (! $scheduled) {
            $this->dispatch($campaign);
        }

        return $campaign;
    }

    /** Start every scheduled campaign that is due, getting how many. */
    public function startDue(): int
    {
        $due = BroadcastCampaign::query()->where('status', 'scheduled')->where('scheduled_at', '<=', now())->get();

        foreach ($due as $campaign) {
            $campaign->update(['status' => 'sending', 'started_at' => now()]);
            $this->dispatch($campaign);
        }

        return $due->count();
    }

    /** Carry on every campaign held at yesterday's daily limit, or stalled because its worker died, getting how many. */
    public function resumeHeld(): int
    {
        $resumed = 0;
        $stalledBefore = now()->subMinutes(max(1, config()->integer('super_admin_security.limits.broadcast_stalled_after_minutes', 15)));

        foreach (BroadcastCampaign::query()->where('status', 'sending')->get(['id', 'updated_at']) as $campaign) {
            $id = $campaign->id;
            $until = Cache::get(SendBroadcastJob::heldKey($id));

            if (is_int($until) && $until <= now()->getTimestamp()) {
                Cache::forget(SendBroadcastJob::heldKey($id));
                dispatch(new SendBroadcastJob($id));
                $resumed++;

                continue;
            }

            if ($until !== null || $campaign->updated_at === null || $campaign->updated_at->isAfter($stalledBefore)) {
                continue;
            }

            BroadcastRecipient::query()->where('campaign_id', $id)->where('status', 'sending')->where('updated_at', '<', $stalledBefore)->update(['status' => 'pending']);

            if (BroadcastRecipient::query()->where('campaign_id', $id)->where('status', 'pending')->exists()) {
                $campaign->touch();
                dispatch(new SendBroadcastJob($id));
                $resumed++;
            }
        }

        return $resumed;
    }

    /**
     * Stop a scheduled or sending campaign; whoever already got it keeps it.
     *
     * @throws AdminRefused
     */
    public function cancel(SuperAdmin $actor, BroadcastCampaign $campaign, string $reason): BroadcastCampaign
    {
        if (! in_array($campaign->status, ['scheduled', 'sending'], true)) {
            throw new AdminRefused('Only a scheduled or sending campaign can be stopped.', 409);
        }

        $campaign->update(['status' => 'cancelled', 'finished_at' => now()]);
        $skipped = BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'pending')->update(['status' => 'cancelled']);
        $this->audit->record($actor, 'broadcasts.cancelled', $campaign, null, ['not_sent' => $skipped], $reason);

        return $campaign;
    }

    /**
     * Take a campaign back out of members' notification bells, getting how many were removed.
     *
     * @throws AdminRefused
     */
    public function recall(SuperAdmin $actor, BroadcastCampaign $campaign, string $reason): int
    {
        if ($campaign->status === 'draft') {
            throw new AdminRefused('A draft was never sent.', 409);
        }

        $removed = Cast::int(InboxNotification::query()->where('data->data->campaign_id', $campaign->id)->delete());
        $campaign->update(['recalled_at' => now()]);
        $this->audit->record($actor, 'broadcasts.recalled', $campaign, null, ['removed' => $removed], $reason);

        return $removed;
    }

    /**
     * Send a campaign again to the people it failed for, getting how many.
     *
     * @throws AdminRefused
     */
    public function retryFailed(SuperAdmin $actor, BroadcastCampaign $campaign, string $reason): int
    {
        if (! in_array($campaign->status, ['sent', 'sending'], true)) {
            throw new AdminRefused('Only a sent campaign can be retried.', 409);
        }

        $count = BroadcastRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);

        if ($count > 0) {
            $campaign->update(['status' => 'sending', 'failed_count' => max(0, $campaign->failed_count - $count), 'finished_at' => null]);
            dispatch(new SendBroadcastJob($campaign->id));
        }

        $this->audit->record($actor, 'broadcasts.retried', $campaign, null, ['recipients' => $count], $reason);

        return $count;
    }

    /**
     * Get who a campaign can reach: marketing leaves out people who opted out, and email alone needs a verified address.
     *
     * @return Builder<User>
     */
    private function reach(BroadcastCampaign $campaign): Builder
    {
        return $this->audiences->query($campaign->audience)
            ->when($campaign->getAttribute('category') !== 'service', fn (Builder $query): Builder => $query->whereNull('marketing_opted_out_at'))
            ->when($campaign->channel === 'email', fn (Builder $query): Builder => $query->whereNotNull('email_verified_at'));
    }

    /** Claim the recipients and queue the sending. */
    private function dispatch(BroadcastCampaign $campaign): void
    {
        $this->reach($campaign)->select('id')->chunkById(500, function (Collection $users) use ($campaign): void {
            $now = now();
            BroadcastRecipient::query()->insertOrIgnore($users->map(fn (User $user): array => ['id' => (string) Str::uuid7(), 'campaign_id' => $campaign->id, 'user_id' => $user->id, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now])->all());
        });

        dispatch(new SendBroadcastJob($campaign->id));
    }
}
