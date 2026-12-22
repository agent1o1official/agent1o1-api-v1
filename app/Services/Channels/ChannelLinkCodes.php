<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Data\Channels\OutgoingMessage;
use App\Models\Auth\User;
use App\Models\Channels\ChannelConversation;
use App\Models\Channels\ChannelIdentity;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Link a sender on a messaging service to a member: the member gets a code in the app and sends `link CODE` from that service, or opens a Telegram link that sends `/start CODE`.
 *
 * A code works once, for thirty minutes, and only on an account of the
 * workspace it was issued in.
 */
final readonly class ChannelLinkCodes
{
    public const int VALID_MINUTES = 30;

    /** An email starting a thread arrives with its subject on top. */
    private const string PATTERN = '/^\s*(?:Subject: (?:[^\n]*\n\s*)?)?(?:link|\/start)\s+([A-Z0-9]{8})\s*$/i';

    public function __construct(private ChannelOutbox $outbox) {}

    /** Issue a code for a member of a workspace. */
    public function issue(Workspace $workspace, User $user): string
    {
        $code = Str::upper(Str::random(8));
        Cache::put($this->key($code), ['workspace_id' => $workspace->id, 'user_id' => $user->id], now()->addMinutes(self::VALID_MINUTES));

        return $code;
    }

    /** Link the sender when the text is a link command, getting whether it was one. */
    public function intercept(ChannelConversation $conversation, ChannelIdentity $identity, string $text): bool
    {
        if (preg_match(self::PATTERN, $text, $match) !== 1) {
            return false;
        }

        $issued = Cache::pull($this->key(Str::upper($match[1])));
        $user = is_array($issued) && Cast::string($issued['workspace_id'] ?? null) === $conversation->workspace_id ? User::query()->find(Cast::string($issued['user_id'] ?? null)) : null;

        if (! $user instanceof User || ! $conversation->workspace->isMember($user)) {
            $this->outbox->send($conversation, new OutgoingMessage("That code didn't work. Get a new one in the app and send it here within ".self::VALID_MINUTES.' minutes.'));

            return true;
        }

        $identity->forceFill(['user_id' => $user->id, 'linked_at' => now(), 'email' => $identity->email ?? $user->email])->save();
        $this->outbox->send($conversation, new OutgoingMessage("Linked to {$user->name}. Your messages here now reach you in {$conversation->workspace->name}."));

        return true;
    }

    /** Get the cache key a code is kept under. */
    private function key(string $code): string
    {
        return "channels:link:{$code}";
    }
}
