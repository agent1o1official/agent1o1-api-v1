<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\OutgoingFile;
use App\Models\Channels\ChannelConversation;

/** A driver whose service takes files, so what an agent or Orb made in a turn follows its reply. */
interface SendsFiles
{
    /** Determine whether the service takes a file of this size. */
    public function canSendFile(int $bytes): bool;

    /** Upload a file into a conversation, getting the service's id for the message. */
    public function sendFile(ChannelConversation $conversation, OutgoingFile $file): string;
}
