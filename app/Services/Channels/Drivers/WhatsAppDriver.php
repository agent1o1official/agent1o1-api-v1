<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\NamesAccountInKeys;
use App\Contracts\Channels\ShowsActivity;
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
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * WhatsApp Business numbers on Meta's Cloud API: checked with the number's id and token, the webhook pasted into Meta by the member, messages and button replies read, replies sent with reply buttons.
 *
 * Outside WhatsApp's 24-hour window a plain message is refused, so it goes
 * out through the approved template the account names, when it has one.
 */
final class WhatsAppDriver implements ChannelDriver, DownloadsFiles, NamesAccountInKeys, ShowsActivity
{
    private const string API = 'https://graph.facebook.com/v21.0/';

    private const int MAX_TEXT = 4096;

    private const int OUTSIDE_WINDOW = 131047;

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::WhatsApp;
    }

    /**
     * Get the validation rules for the credentials.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return [
            'phone_number_id' => ['required', 'string', 'regex:/^\d{5,30}$/'],
            'access_token' => ['required', 'string', 'min:20'],
            'app_secret' => ['required', 'string', 'min:16'],
            'template_name' => ['nullable', 'string', 'max:512'],
            'template_language' => ['nullable', 'string', 'max:16'],
        ];
    }

    /** Check the number and token with Meta. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        $id = $account->credential('phone_number_id') ?? '';

        try {
            $number = $this->call($account, 'get', "{$id}?fields=display_phone_number,verified_name");
        } catch (RuntimeException) {
            throw new ChannelConnectFailed('Meta refused the phone number id or access token.');
        }

        return new ConnectedAccount($id, trim(Cast::string($number->json('verified_name')).' '.Cast::string($number->json('display_phone_number'))) ?: null);
    }

    /** Get the account the keys are for. */
    public function accountNamedInKeys(ChannelAccount $account): string
    {
        return $account->credential('phone_number_id') ?? '';
    }

    /** The webhook lives in Meta's dashboard, so there is nothing to undo here. */
    public function disconnect(ChannelAccount $account): void {}

    /** Answer Meta's subscription check with the account's verify token. */
    public function handshake(Request $request, ChannelAccount $account): ?SymfonyResponse
    {
        if (! $request->isMethod('GET')) {
            return null;
        }

        $valid = $request->query('hub_mode') === 'subscribe' && hash_equals($account->webhook_secret, Cast::string($request->query('hub_verify_token')));

        return new SymfonyResponse($valid ? Cast::string($request->query('hub_challenge')) : 'Forbidden', $valid ? 200 : 403, ['Content-Type' => 'text/plain']);
    }

    /**
     * Read messages and button replies, checking Meta's signature with the app secret.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $account->credential('app_secret') ?? '');

        if (! hash_equals($expected, Cast::string($request->header('X-Hub-Signature-256')))) {
            throw new InvalidChannelSignature;
        }

        $messages = [];

        foreach (Cast::rows($request->input('entry', [])) as $entry) {
            foreach (Cast::rows($entry['changes'] ?? []) as $change) {
                $value = Cast::array($change['value'] ?? []);

                if (Cast::string(Cast::array($value['metadata'] ?? [])['phone_number_id'] ?? null) !== $account->external_id) {
                    continue;
                }

                $names = [];

                foreach (Cast::rows($value['contacts'] ?? []) as $contact) {
                    $names[Cast::string($contact['wa_id'] ?? null)] = Cast::string(Cast::array($contact['profile'] ?? [])['name'] ?? null);
                }

                foreach (Cast::rows($value['messages'] ?? []) as $message) {
                    $inbound = $this->message($message, $names);

                    if ($inbound instanceof InboundMessage) {
                        $messages[] = $inbound;
                    }
                }
            }
        }

        return $messages;
    }

    /** Send a message, as reply buttons when it has them, through the template when outside the 24-hour window. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $account = $conversation->account;
        $to = Cast::string(($conversation->context ?? [])['wa_id'] ?? null);
        $text = mb_substr($message->text, 0, $message->buttons === [] ? self::MAX_TEXT : 1024);
        $body = $message->buttons === []
            ? ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => false]]
            : ['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => $text], 'action' => ['buttons' => array_map(fn (Button $button): array => ['type' => 'reply', 'reply' => ['id' => substr($button->id, 0, 256), 'title' => mb_substr($button->label, 0, 20)]], array_slice($message->buttons, 0, 3))]]];
        $template = $account->credential('template_name');

        // Meta can accept a plain message and only report it undelivered later, so a closed window goes straight to the template.
        if ($template !== null && $conversation->last_inbound_at?->lt(now()->subDay()) === true) {
            return $this->deliver($account, $to, $this->template($account, $template, $message->text));
        }

        try {
            return $this->deliver($account, $to, $body);
        } catch (RuntimeException $exception) {
            if ($exception->getCode() !== self::OUTSIDE_WINDOW || $template === null) {
                throw $exception;
            }

            return $this->deliver($account, $to, $this->template($account, $template, $message->text));
        }
    }

    /** Mark the message read and show typing until the reply arrives. */
    public function showPickedUp(ChannelConversation $conversation, InboundMessage $inbound): void
    {
        if (($inbound->externalMessageId ?? '') === '') {
            return;
        }

        $account = $conversation->account;
        $this->call($account, 'post', ($account->credential('phone_number_id') ?? '').'/messages', ['messaging_product' => 'whatsapp', 'status' => 'read', 'message_id' => $inbound->externalMessageId, 'typing_indicator' => ['type' => 'text']]);
    }

    /**
     * Put the text into the account's approved template, as one line.
     *
     * @return array<string, mixed>
     */
    private function template(ChannelAccount $account, string $name, string $text): array
    {
        return ['type' => 'template', 'template' => [
            'name' => $name,
            'language' => ['code' => $account->credential('template_language') ?? 'en'],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $text)), 0, 1000)]]]],
        ]];
    }

    /** Fetch a file someone sent: Meta gives an address for its id, opened with the same token. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        $url = Cast::string($this->call($account, 'get', rawurlencode($file->ref))->json('url'));
        $host = Cast::string(parse_url($url, PHP_URL_HOST));

        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || preg_match('/(^|\.)(fbsbx\.com|facebook\.com|fbcdn\.net|whatsapp\.net)$/', $host) !== 1) {
            throw new RuntimeException('WhatsApp gave an address that isn\'t Meta\'s.');
        }

        $response = Http::withToken($account->credential('access_token') ?? '')->timeout(30)->get($url);

        return $response->successful() ? $response->body() : throw new RuntimeException("WhatsApp wouldn't give the file: HTTP {$response->status()}.");
    }

    /** Get what WhatsApp can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: true, maxTextLength: self::MAX_TEXT, maxButtons: 3, manualWebhook: true);
    }

    /**
     * Turn one webhook message into an inbound message, or null for kinds it doesn't read.
     *
     * @param  array<mixed>  $message
     * @param  array<string, string>  $names
     */
    private function message(array $message, array $names): ?InboundMessage
    {
        $from = Cast::string($message['from'] ?? null);
        $type = Cast::string($message['type'] ?? null);
        $interactive = Cast::array($message['interactive'] ?? []);
        $reply = Cast::array($interactive['button_reply'] ?? $interactive['list_reply'] ?? []);

        [$text, $button] = match ($type) {
            'text' => [Cast::string(Cast::array($message['text'] ?? [])['body'] ?? null), null],
            'interactive' => [Cast::string($reply['title'] ?? null), Cast::string($reply['id'] ?? null)],
            'button' => [Cast::string(Cast::array($message['button'] ?? [])['text'] ?? null), Cast::string(Cast::array($message['button'] ?? [])['payload'] ?? null)],
            default => [Cast::string(Cast::array($message[$type] ?? [])['caption'] ?? null), null],
        };
        $media = in_array($type, ['image', 'document', 'audio', 'voice', 'video', 'sticker'], true) ? Cast::array($message[$type] ?? []) : [];
        $files = isset($media['id']) ? [new ChannelFile(Cast::string($media['id']), Cast::string($media['filename'] ?? match ($type) {
            'image', 'sticker' => 'image.jpg',
            'audio', 'voice' => 'voice.ogg',
            default => $type,
        }), isset($media['mime_type']) ? Cast::string($media['mime_type']) : null)] : [];

        if ($from === '' || (trim($text) === '' && $button === null && $files === [])) {
            return null;
        }

        return new InboundMessage(
            eventId: Cast::string($message['id'] ?? null),
            externalUserId: $from,
            threadKey: $from,
            text: trim($text),
            displayName: ($names[$from] ?? '') !== '' ? $names[$from] : null,
            phone: '+'.$from,
            buttonId: $button,
            externalMessageId: Cast::string($message['id'] ?? null),
            context: ['wa_id' => $from],
            files: $files,
        );
    }

    /**
     * Post a message to the number's messages endpoint.
     *
     * @param  array<string, mixed>  $body
     */
    private function deliver(ChannelAccount $account, string $to, array $body): string
    {
        return Cast::string($this->call($account, 'post', ($account->credential('phone_number_id') ?? '').'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $to, ...$body])->json('messages.0.id'));
    }

    /**
     * Call the Graph API, refusing what it didn't accept with Meta's error code.
     *
     * @param  array<string, mixed>  $body
     */
    private function call(ChannelAccount $account, string $method, string $path, array $body = []): Response
    {
        $request = Http::withToken($account->credential('access_token') ?? '')->timeout(15)->asJson();

        try {
            $response = $method === 'get' ? $request->get(self::API.$path) : $request->post(self::API.$path, $body);
        } catch (ConnectionException) {
            throw new RuntimeException("WhatsApp couldn't be reached.");
        }

        if ($response->failed()) {
            $code = Cast::int($response->json('error.code'));

            throw new RuntimeException('WhatsApp refused the call: '.Cast::string($response->json('error.message') ?? "HTTP {$response->status()}"), $code);
        }

        return $response;
    }
}
