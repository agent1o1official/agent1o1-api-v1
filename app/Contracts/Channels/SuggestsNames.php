<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelAccount;

/** A destination that can suggest names while someone types one in a channel, such as the agents a Discord member can pick. */
interface SuggestsNames
{
    /**
     * Get the names that match what has been typed so far, best first.
     *
     * @return list<string>
     */
    public function suggestNames(ChannelAccount $account, string $typed): array;
}
