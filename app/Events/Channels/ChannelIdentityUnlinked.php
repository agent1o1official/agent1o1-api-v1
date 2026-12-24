<?php

declare(strict_types=1);

namespace App\Events\Channels;

use App\Models\Channels\ChannelIdentity;
use Illuminate\Foundation\Events\Dispatchable;

/** A member was unlinked from their sender on a messaging service, so nothing meant for them should go there any more. */
final readonly class ChannelIdentityUnlinked
{
    use Dispatchable;

    public function __construct(public ChannelIdentity $identity, public string $userId) {}
}
