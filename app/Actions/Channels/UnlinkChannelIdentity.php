<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Events\Channels\ChannelIdentityUnlinked;
use App\Models\Channels\ChannelIdentity;

/** Unlink a sender from the member it was linked to. */
final readonly class UnlinkChannelIdentity
{
    /** Unlink it, telling the areas that route to the member's chats. */
    public function handle(ChannelIdentity $identity): void
    {
        $userId = $identity->user_id;

        $identity->forceFill(['user_id' => null, 'linked_at' => null])->save();

        if ($userId !== null) {
            event(new ChannelIdentityUnlinked($identity, $userId));
        }
    }
}
