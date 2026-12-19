<?php

declare(strict_types=1);

namespace App\Contracts\Channels;

use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The one place that talks to a messaging service: connecting an account, reading its webhooks, and sending. */
interface ChannelDriver
{
    /** Get the service it talks to. */
    public function kind(): ChannelKind;

    /**
     * Get the validation rules for the credentials a member pastes in to connect.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array;

    /**
     * Check the credentials with the service and point its webhook at the account's URL.
     *
     * @throws ChannelConnectFailed
     */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount;

    /** Stop the service sending to the account's URL; best effort. */
    public function disconnect(ChannelAccount $account): void;

    /** Answer a verification call the service makes before sending events, or null when the request is an event. */
    public function handshake(Request $request, ChannelAccount $account): ?Response;

    /**
     * Read the messages in a webhook call, refusing one the service didn't sign.
     *
     * @return list<InboundMessage>
     *
     * @throws InvalidChannelSignature
     */
    public function parse(Request $request, ChannelAccount $account): array;

    /** Send a message into a conversation, getting the service's id for it. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string;

    /** Get what the service can show. */
    public function capabilities(): ChannelCapabilities;
}
