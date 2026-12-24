<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\AccountProfile;
use App\Models\Channels\ChannelAccount;

/** A destination that gives the accounts routed to it their own name and description, such as the agent a bot answers as. */
interface DescribesAccount
{
    /** Get how the account presents itself; null keeps the platform's own text. */
    public function profile(ChannelAccount $account): ?AccountProfile;
}
