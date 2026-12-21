<?php

declare(strict_types=1);

namespace App\Jobs\Channels;

use App\Actions\Channels\RefreshAccountProfile;
use App\Models\Channels\ChannelAccount;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/** Set how one account presents itself on its service off the request, as each service may take a while to answer. */
#[Tries(3)]
#[Timeout(55)]
final class RefreshAccountProfileJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(public string $accountId)
    {
        $this->afterCommit();
    }

    /** Refresh it, when the account is still there. */
    public function handle(RefreshAccountProfile $refresh): void
    {
        $account = ChannelAccount::query()->find($this->accountId);

        if ($account instanceof ChannelAccount) {
            $refresh->handle($account);
        }
    }
}
