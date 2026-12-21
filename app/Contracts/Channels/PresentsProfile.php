<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelAccount;

/** A driver that sets how an account presents itself on its service, such as a Telegram bot's menu and description. */
interface PresentsProfile
{
    /** Set the account's profile from whatever it answers to now; an account that refuses keeps working without it. */
    public function present(ChannelAccount $account): void;
}
