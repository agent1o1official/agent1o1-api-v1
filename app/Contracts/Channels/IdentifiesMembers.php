<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\InboundMessage;
use App\Models\Auth\User;
use App\Models\Channels\ChannelAccount;

/** A driver whose service vouches for its users' work emails, so a sender who is a workspace member is known without a link code. */
interface IdentifiesMembers
{
    /** Find the workspace member who sent the message, by the email the service holds for them. */
    public function memberOf(ChannelAccount $account, InboundMessage $inbound): ?User;
}
