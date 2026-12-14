<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;

/** A channel whose account can start a conversation itself, in one of its places: a Slack channel, a Discord channel, a Telegram group. */
interface PostsToPlaces
{
    /**
     * List the places the account can post in; is_member says whether it is in it yet.
     *
     * @return list<array{id: string, name: string, type: string, is_member: bool}>
     */
    public function places(ChannelAccount $account): array;

    /**
     * Get the thread key and context a new conversation in a place starts with.
     *
     * @return array{thread_key: string, context: array<string, mixed>}
     */
    public function startAt(ChannelAccount $account, string $place): array;

    /**
     * Get the thread key and context once the first post is out, so replies to it carry the conversation on; null keeps them.
     *
     * @return ?array{thread_key: string, context: array<string, mixed>}
     */
    public function afterFirstPost(ChannelConversation $conversation, string $postedId): ?array;
}
