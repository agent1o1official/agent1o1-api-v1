<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A public chat page of the app's own, at /a/{slug}: the link is the account's id, and visitors write through the page's endpoints rather than a webhook.
 *
 * A reply is already in the message log the page reads, so sending has
 * nothing more to do.
 */
final class WebDriver implements ChannelDriver
{
    public const string SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9]|-(?!-)){1,62}[a-z0-9]$/';

    /** Links the app or the platform could want. */
    public const array RESERVED = ['admin', 'api', 'app', 'help', 'login', 'new', 'settings', 'signup', 'support'];

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Web;
    }

    /**
     * Get the validation rules: the page's link.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return ['slug' => ['required', 'string', 'regex:'.self::SLUG_PATTERN, 'not_in:'.implode(',', self::RESERVED)]];
    }

    /** Take the link. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        $slug = $account->credential('slug') ?? '';

        return new ConnectedAccount($slug, $slug);
    }

    /** Nothing to undo: the link is free once the account is gone. */
    public function disconnect(ChannelAccount $account): void {}

    /** There is no service to verify. */
    public function handshake(Request $request, ChannelAccount $account): ?Response
    {
        return null;
    }

    /** Refuse every webhook call: visitors only write through the page. */
    public function parse(Request $request, ChannelAccount $account): array
    {
        throw new InvalidChannelSignature;
    }

    /** Leave the reply in the log, where the page reads it. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        return (string) Str::uuid7();
    }

    /** Get what the page can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: false, maxTextLength: 100000, maxButtons: 0);
    }
}
