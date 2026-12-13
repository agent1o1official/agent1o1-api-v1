<?php

declare(strict_types=1);

namespace App\Services\Admin\Growth;

use App\Exceptions\Admin\AdminRefused;
use App\Jobs\Admin\SendBroadcastJob;
use App\Models\Admin\BroadcastCampaign;
use App\Models\Admin\BroadcastRecipient;
use App\Models\Admin\SuperAdmin;
use App\Models\Auth\User;
use App\Notifications\Admin\BroadcastMessage;
use App\Services\Admin\Audit\AdminAudit;
use App\Services\Notifications\Audiences;
use Illuminate\Database\Eloquent\Collection;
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
        $query = $this->audiences->query($campaign->audience);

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

        $count = $this->audiences->query($campaign->audience)->count();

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

    /** Claim the recipients and queue the sending. */
    private function dispatch(BroadcastCampaign $campaign): void
    {
        $this->audiences->query($campaign->audience)->select('id')->chunkById(500, function (Collection $users) use ($campaign): void {
            $now = now();
            BroadcastRecipient::query()->insertOrIgnore($users->map(fn (User $user): array => ['id' => (string) Str::uuid7(), 'campaign_id' => $campaign->id, 'user_id' => $user->id, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now])->all());
        });

        dispatch(new SendBroadcastJob($campaign->id));
    }
}
