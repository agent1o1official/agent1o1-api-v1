<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelConversation;

/** A driver whose service lets a sent message be changed, so a reply can be shown while it is written. */
interface EditsMessages
{
    /** Replace the text of a message it sent. */
    public function edit(ChannelConversation $conversation, string $messageId, string $text): void;
}
