<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Data\Channels\Button;
use App\Data\Channels\ChannelCapabilities;
use App\Data\Channels\ChannelFile;
use App\Data\Channels\ConnectedAccount;
use App\Data\Channels\InboundMessage;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Channels\ChannelKind;
use App\Exceptions\Channels\ChannelConnectFailed;
use App\Exceptions\Channels\InvalidChannelSignature;
use App\Models\Channels\ChannelAccount;
use App\Models\Channels\ChannelConversation;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** A messaging service standing in for Telegram: messages come as JSON, sends are kept. */
final class FakeChannelDriver implements ChannelDriver, DownloadsFiles
{
    /** @var list<array{conversation: string, text: string, buttons?: list<string>}> */
    public array $sent = [];

    public ?string $connectedWebhook = null;

    public bool $failSends = false;

    /** @var array<string, string> bytes by file ref */
    public array $fileBytes = [];

    public function kind(): ChannelKind
    {
        return ChannelKind::Telegram;
    }

    public function credentialRules(): array
    {
        return ['token' => ['required', 'string']];
    }

    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        if ($account->credential('token') === 'bad') {
            throw new ChannelConnectFailed('The bot token was refused.');
        }

        $this->connectedWebhook = $webhookUrl;

        return new ConnectedAccount('bot-'.$account->credential('token'), 'Fake bot');
    }

    public function disconnect(ChannelAccount $account): void {}

    public function handshake(Request $request, ChannelAccount $account): ?SymfonyResponse
    {
        return $request->isMethod('GET') ? new Response($request->string('challenge')->toString()) : null;
    }

    public function parse(Request $request, ChannelAccount $account): array
    {
        if ($request->header('X-Fake-Signature') !== 'ok') {
            throw new InvalidChannelSignature;
        }

        return array_map(fn (array $message): InboundMessage => new InboundMessage(
            eventId: Cast::string($message['id']),
            externalUserId: Cast::string($message['from']),
            threadKey: Cast::string($message['chat']),
            text: Cast::string($message['text'] ?? ''),
            displayName: isset($message['name']) ? Cast::string($message['name']) : null,
            buttonId: isset($message['button']) ? Cast::string($message['button']) : null,
            context: ['chat_id' => $message['chat']],
            files: array_map(fn (array $file): ChannelFile => new ChannelFile(Cast::string($file['ref']), Cast::string($file['name']), isset($file['type']) ? Cast::string($file['type']) : null), Cast::rows($message['files'] ?? [])),
        ), Cast::rows($request->array('messages')));
    }

    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        if ($this->failSends) {
            throw new RuntimeException('The service is down.');
        }

        $this->sent[] = ['conversation' => $conversation->id, 'text' => $message->text, ...($message->buttons === [] ? [] : ['buttons' => array_map(fn (Button $button): string => $button->id, $message->buttons)])];

        return 'msg-'.count($this->sent);
    }

    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        return $this->fileBytes[$file->ref] ?? throw new RuntimeException('The file is gone.');
    }

    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true);
    }
}
