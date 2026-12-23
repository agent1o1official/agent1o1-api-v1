<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelAccount;

/** A driver whose keys say which account they are for, so another account's can be refused before the service is asked, which would move that account's webhook. */
interface NamesAccountInKeys
{
    /** Get the service's id of the account its keys are for. */
    public function accountNamedInKeys(ChannelAccount $account): string;
}
