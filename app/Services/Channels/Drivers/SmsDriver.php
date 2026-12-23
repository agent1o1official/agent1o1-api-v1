<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\AcknowledgesEvents;
use App\Contracts\Channels\ChannelDriver;
use App\Contracts\Channels\DownloadsFiles;
use App\Contracts\Channels\NamesAccountInKeys;
use App\Contracts\Channels\RoutesByPayload;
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
use App\Models\Channels\ChannelMessage;
use App\Services\Channels\PlatformSms;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * SMS on a Twilio number: connecting points the number's incoming messages at the account's URL; each text must carry Twilio's signature, and replies go out from the same number.
 *
 * Buttons are written as options the person can text back. Workspaces without a
 * number can use the platform's shared one, routed by the sender's linked mobile.
 */
final readonly class SmsDriver implements AcknowledgesEvents, ChannelDriver, DownloadsFiles, NamesAccountInKeys, RoutesByPayload
{
    private const string API = 'https://api.twilio.com/2010-04-01/Accounts/';

    private const int MAX_TEXT = 1600;

    /** Create a new driver instance. */
    public function __construct(private PlatformSms $platform) {}

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Sms;
    }

    /**
     * Get the validation rules for the Twilio credentials.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return [
            'account_sid' => ['required', 'string', 'regex:/^AC[0-9a-fA-F]{32}$/'],
            'auth_token' => ['required', 'string', 'min:16'],
            'phone_number' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
        ];
    }

    /** Check the number belongs to the Twilio account and point its incoming texts here. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        $number = $account->credential('phone_number') ?? '';
        $found = $this->api($account)->get($this->base($account).'IncomingPhoneNumbers.json', ['PhoneNumber' => $number]);
        $sid = Cast::string(Cast::array(Cast::rows($found->json('incoming_phone_numbers', []))[0] ?? [])['sid'] ?? null);

        if ($found->failed() || $sid === '') {
            throw new ChannelConnectFailed('Twilio refused the credentials, or the number is not on that account.');
        }

        $updated = $this->api($account)->asForm()->post($this->base($account)."IncomingPhoneNumbers/{$sid}.json", ['SmsUrl' => $webhookUrl, 'SmsMethod' => 'POST']);

        if ($updated->failed()) {
            throw new ChannelConnectFailed("Twilio wouldn't point the number's messages here.");
        }

        $account->settings = [...$account->settings ?? [], 'number_sid' => $sid];

        return new ConnectedAccount($number, $number);
    }

    /** Get the account the keys are for. */
    public function accountNamedInKeys(ChannelAccount $account): string
    {
        return $account->credential('phone_number') ?? '';
    }

    /** Stop the number sending here; best effort. */
    public function disconnect(ChannelAccount $account): void
    {
        $sid = Cast::string($account->settings['number_sid'] ?? null);

        if ($sid !== '') {
            $this->api($account)->asForm()->post($this->base($account)."IncomingPhoneNumbers/{$sid}.json", ['SmsUrl' => '']);
        }
    }

    /** Check the shared number's signature before anything is counted or looked up for the sender it names; there is nothing to answer. */
    public function platformHandshake(Request $request): ?Response
    {
        if ($this->platform->isConfigured()) {
            $this->verify($request, $this->platform->credential('auth_token'));
        }

        return null;
    }

    /** Find the account a text to the shared number is for. */
    public function accountFor(Request $request): ?ChannelAccount
    {
        return $this->platform->isConfigured() && Cast::string($request->input('To')) === $this->platform->credential('phone_number') ? $this->platform->accountForSender(Cast::string($request->input('From'))) : null;
    }

    /** Twilio makes no verification call. */
    public function handshake(Request $request, ChannelAccount $account): ?Response
    {
        return null;
    }

    /**
     * Read a text, checking Twilio's signature over the URL and the posted fields.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        $this->verify($request, $this->credential($account, 'auth_token'));

        $from = Cast::string($request->input('From'));
        $text = trim(Cast::string($request->input('Body')));

        $files = [];

        for ($index = 0; $index < min(10, Cast::int($request->input('NumMedia'))); $index++) {
            $type = Cast::string($request->input("MediaContentType{$index}"));
            $files[] = new ChannelFile(Cast::string($request->input("MediaUrl{$index}")), (str_starts_with($type, 'audio/') ? 'audio' : 'media').'-'.($index + 1), $type);
        }

        if ($from === '' || ($text === '' && $files === [])) {
            return [];
        }

        return [new InboundMessage(
            eventId: Cast::string($request->input('MessageSid')),
            externalUserId: $from,
            threadKey: $from,
            text: $text,
            phone: $from,
            externalMessageId: Cast::string($request->input('MessageSid')),
            context: ['to' => $from],
            files: $files,
        )];
    }

    /**
     * Refuse a call Twilio didn't sign, over the URL and the posted fields.
     *
     * @throws InvalidChannelSignature
     */
    private function verify(Request $request, string $token): void
    {
        $fields = $request->post();
        $body = $request->getContent();

        // Twilio signs the fields as it posted them, before Laravel trims them.
        if ($body !== '') {
            parse_str($body, $fields);
        }

        ksort($fields);
        $signed = $request->fullUrl();

        foreach ($fields as $key => $value) {
            $signed .= $key.Cast::string($value);
        }

        if (! hash_equals(base64_encode(hash_hmac('sha1', $signed, $token, true)), Cast::string($request->header('X-Twilio-Signature')))) {
            throw new InvalidChannelSignature;
        }
    }

    /** Fetch a picture message's file, only ever sending the login to Twilio. */
    public function download(ChannelAccount $account, ChannelFile $file): string
    {
        if (parse_url($file->ref, PHP_URL_SCHEME) !== 'https' || parse_url($file->ref, PHP_URL_HOST) !== 'api.twilio.com') {
            throw new RuntimeException('That file isn\'t kept by Twilio.');
        }

        $response = Http::withBasicAuth($this->credential($account, 'account_sid'), $this->credential($account, 'auth_token'))->timeout(30)->get($file->ref);

        return $response->successful() ? $response->body() : throw new RuntimeException("Twilio wouldn't give the file: HTTP {$response->status()}.");
    }

    /** Answer Twilio with an empty TwiML reply; the real answer is sent later. */
    public function acknowledge(Request $request, array $messages): Response
    {
        return new Response('<?xml version="1.0" encoding="UTF-8"?><Response></Response>', 200, ['Content-Type' => 'text/xml']);
    }

    /** Send a text from the account's number. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $account = $conversation->account;
        $body = $message->text.($message->buttons === [] ? '' : "\n\nReply: ".implode(' / ', array_map(fn (Button $button): string => $button->label, $message->buttons)));
        $signature = $this->platform->isPlatform($account) ? Cast::string(config('channels.sms.platform.signature')) : '';
        $body .= $signature === '' ? '' : "\n{$signature}";
        $sent = $this->sentParts($message);

        foreach ($this->parts($body) as $index => $part) {
            if (isset($sent[$index])) {
                continue;
            }

            $response = $this->api($account)->asForm()->post($this->base($account).'Messages.json', [
                'From' => $this->credential($account, 'phone_number'),
                'To' => Cast::string(($conversation->context ?? [])['to'] ?? null),
                'Body' => $part,
            ]);

            if ($response->failed()) {
                throw new RuntimeException('Twilio refused the message: '.Cast::string($response->json('message') ?? "HTTP {$response->status()}"));
            }

            $sent[$index] = Cast::string($response->json('sid'));
            $this->rememberSentParts($message, $sent);
        }

        return Cast::string(end($sent));
    }

    /**
     * Get the accepted parts of a message a first attempt got partly through, by position, so a retry carries on after them.
     *
     * @return array<int, string>
     */
    private function sentParts(OutgoingMessage $message): array
    {
        $stored = $message->deliveryId === null ? null : ChannelMessage::query()->find($message->deliveryId)?->payload['sent_parts'] ?? null;

        return is_array($stored) ? array_values(array_map(Cast::string(...), $stored)) : [];
    }

    /**
     * Record the provider ids of the parts accepted so far on the message's log row.
     *
     * @param  array<int, string>  $sent
     */
    private function rememberSentParts(OutgoingMessage $message, array $sent): void
    {
        $logged = $message->deliveryId === null ? null : ChannelMessage::query()->find($message->deliveryId);

        $logged?->forceFill(['payload' => [...$logged->payload ?? [], 'sent_parts' => $sent]])->save();
    }

    /**
     * Split a long text into numbered texts at line or word breaks, up to the configured number; the last says the rest is in the app.
     *
     * @return list<string>
     */
    private function parts(string $body): array
    {
        if (mb_strlen($body) <= self::MAX_TEXT) {
            return [$body];
        }

        $max = max(1, config()->integer('channels.sms.max_parts', 3));
        $room = self::MAX_TEXT - 12;
        $parts = [];
        $rest = $body;

        while ($rest !== '' && count($parts) < $max) {
            $cut = mb_strlen($rest) <= $room ? mb_strlen($rest) : $this->breakBefore($rest, $room);
            $parts[] = rtrim(mb_substr($rest, 0, $cut));
            $rest = ltrim(mb_substr($rest, $cut));
        }

        if ($rest !== '') {
            $parts[count($parts) - 1] = mb_substr($parts[count($parts) - 1], 0, $room - 30).'… (the rest is in the app)';
        }

        $total = count($parts);

        return array_map(fn (string $part, int $index): string => $part.' ('.($index + 1)."/{$total})", $parts, array_keys($parts));
    }

    /** Find where to break a text before a length: the last line break, else the last space, else the length itself. */
    private function breakBefore(string $text, int $length): int
    {
        $head = mb_substr($text, 0, $length);
        $break = mb_strrpos($head, "\n");
        $break = $break === false || $break < $length / 2 ? mb_strrpos($head, ' ') : $break;

        return $break === false || $break < $length / 2 ? $length : $break;
    }

    /** Get a Twilio credential: the shared number's for a hidden account, else the account's own. */
    private function credential(ChannelAccount $account, string $key): string
    {
        return $this->platform->isPlatform($account) ? $this->platform->credential($key) : ($account->credential($key) ?? '');
    }

    /** Get what SMS can show: a long reply goes out as several numbered texts. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: false, maxTextLength: (self::MAX_TEXT - 12) * max(1, config()->integer('channels.sms.max_parts', 3)), maxButtons: 0);
    }

    /** Get the Twilio client for an account. */
    private function api(ChannelAccount $account): PendingRequest
    {
        return Http::withBasicAuth($this->credential($account, 'account_sid'), $this->credential($account, 'auth_token'))->timeout(15)->acceptJson();
    }

    /** Get the account's API base. */
    private function base(ChannelAccount $account): string
    {
        return self::API.$this->credential($account, 'account_sid').'/';
    }
}
