<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\ConnectedAccount;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Models\Channels\ChannelAccount;

/** A driver that checks the new keys of a connected account in its own way, as connecting again would lose something. */
interface ChecksReplacedKeys
{
    /**
     * Check the new keys with the service and point its webhook at the account's URL.
     *
     * @throws ChannelConnectFailed
     */
    public function checkReplacedKeys(ChannelAccount $account, string $webhookUrl): ConnectedAccount;
}
