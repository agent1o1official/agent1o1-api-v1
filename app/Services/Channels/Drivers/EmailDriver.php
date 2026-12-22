<?php

declare(strict_types=1);

namespace App\Services\Channels\Drivers;

use App\Contracts\Channels\ChannelDriver;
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
use App\Services\Channels\PlatformEmail;
use App\Services\Channels\SenderProof;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Email: each account gets its own address on the inbound domain; mail to it arrives from the inbound provider (Postmark's JSON webhook) at one shared URL with a token, and replies go out by mail in the same thread.
 *
 * Buttons are written as lines the person can reply with.
 */
final readonly class EmailDriver implements ChannelDriver, RoutesByPayload
{
    /**
     * Create a new driver instance.
     */
    public function __construct(private SenderProof $senderProof, private PlatformEmail $platformEmail) {}

    /** Get the service it talks to. */
    public function kind(): ChannelKind
    {
        return ChannelKind::Email;
    }

    /**
     * Get the validation rules: an optional first part for the address.
     *
     * @return array<string, list<mixed>>
     */
    public function credentialRules(): array
    {
        return ['local_part' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9][a-z0-9.-]*$/']];
    }

    /** Give the account its address. */
    public function connect(ChannelAccount $account, string $webhookUrl): ConnectedAccount
    {
        $domain = Cast::string(config('channels.email.inbound_domain'));

        if ($domain === '') {
            throw new ChannelConnectFailed("Email isn't set up on this server.");
        }

        $local = $account->credential('local_part') ?? Str::lower(Str::random(10));
        $address = "{$local}@{$domain}";

        // The shared address belongs to the platform; an account holding it would receive every member's mail to Orb.
        if ($this->platformEmail->isAddress($address)) {
            throw new ChannelConnectFailed('That address is reserved. Pick another.');
        }

        return new ConnectedAccount($address, $address);
    }

    /** Nothing to undo: the address stops routing once the account is gone. */
    public function disconnect(ChannelAccount $account): void {}

    /** Mail makes no verification call. */
    public function handshake(Request $request, ChannelAccount $account): ?Response
    {
        return null;
    }

    /** Refuse a call without the inbound token; there is nothing else to answer. */
    public function platformHandshake(Request $request): ?Response
    {
        $token = Cast::string(config('channels.email.inbound_token'));

        if ($token === '' || ! hash_equals($token, Cast::string($request->query('token')))) {
            throw new InvalidChannelSignature;
        }

        return null;
    }

    /** Find the account the mail was sent to; mail to the shared address goes to the proven sender's own workspace. */
    public function accountFor(Request $request): ?ChannelAccount
    {
        $recipients = array_map(fn (array $to): string => Str::lower(Cast::string($to['Email'] ?? null)), [...Cast::rows($request->input('ToFull', [])), ...Cast::rows($request->input('CcFull', []))]);

        if ($recipients === []) {
            return null;
        }

        $account = ChannelAccount::query()->where('kind', ChannelKind::Email)->whereIn('external_id', $recipients)->first();

        if ($account instanceof ChannelAccount || ! array_any($recipients, $this->platformEmail->isAddress(...))) {
            return $account;
        }

        $sender = $this->sender($request);

        return $sender !== '' && $this->isProven($sender, $request) ? $this->platformEmail->accountFor($sender) : null;
    }

    /**
     * Read the mail: the reply without the quoted thread, one conversation per sender; one whose sender can't be proven is dropped, as anyone can write any From address.
     *
     * @return list<InboundMessage>
     */
    public function parse(Request $request, ChannelAccount $account): array
    {
        $from = Cast::array($request->input('FromFull', []));
        $email = $this->sender($request);
        $text = $this->capped(trim($this->subjectLine($request).trim(Cast::string($request->input('StrippedTextReply')) ?: Cast::string($request->input('TextBody')))));

        $files = array_values(array_map(fn (array $file): ChannelFile => new ChannelFile('email', Cast::string($file['Name'] ?? 'attachment'), isset($file['ContentType']) ? Cast::string($file['ContentType']) : null, isset($file['ContentLength']) ? Cast::int($file['ContentLength']) : null, (string) base64_decode(Cast::string($file['Content']), true)), array_filter(Cast::rows($request->input('Attachments', [])), fn (array $file): bool => filled($file['Content'] ?? null) && blank($file['ContentID'] ?? null))));

        if ($email === '' || ($text === '' && $files === []) || $email === $account->external_id || $this->isAutomatic($email, $request)) {
            return [];
        }

        if (! $this->isProven($email, $request)) {
            Log::info('An email was dropped because its sender could not be proven.', ['account_id' => $account->id, 'domain' => Str::afterLast($email, '@')]);

            return [];
        }

        $messageId = Cast::string($request->input('MessageID'));

        return [new InboundMessage(
            eventId: $messageId !== '' ? $messageId : hash('sha256', $email.$text),
            externalUserId: $email,
            threadKey: $email,
            text: $text,
            displayName: Cast::string($from['Name'] ?? null) ?: null,
            email: $email,
            externalMessageId: $messageId,
            context: ['to' => $email, 'subject' => Cast::string($request->input('Subject')), 'in_reply_to' => $this->headerValue($request, 'Message-ID') ?? $messageId, 'references' => $this->headerValue($request, 'References') ?? ''],
            files: $files,
        )];
    }

    /** Determine whether a machine sent the mail, such as an out-of-office or a bounce, as answering one can loop for ever. */
    private function isAutomatic(string $sender, Request $request): bool
    {
        $submitted = Str::lower(trim($this->headerValue($request, 'Auto-Submitted') ?? ''));
        $precedence = Str::lower(trim($this->headerValue($request, 'Precedence') ?? ''));

        return ($submitted !== '' && $submitted !== 'no')
            || in_array($precedence, ['bulk', 'junk', 'auto_reply'], true)
            || $this->headerValue($request, 'X-Autoreply') !== null
            || Str::startsWith($sender, ['mailer-daemon@', 'postmaster@']);
    }

    /** Get the subject to put before the body of a mail that starts a thread, as it often carries the question; a reply's subject only repeats it. */
    private function subjectLine(Request $request): string
    {
        $subject = trim(Cast::string($request->input('Subject')));
        $startsThread = blank($this->headerValue($request, 'References')) && blank($this->headerValue($request, 'In-Reply-To'));

        return $startsThread && $subject !== '' ? "Subject: {$subject}\n\n" : '';
    }

    /** Cut a long body to the most characters one email may bring in, so a huge mail can't fill the model's context. */
    private function capped(string $text): string
    {
        $most = config()->integer('channels.email.max_body_chars', 20000);

        return mb_strlen($text) > $most ? rtrim(mb_substr($text, 0, $most - 1)).'…' : $text;
    }

    /** Get the sender's address. */
    private function sender(Request $request): string
    {
        return Str::lower(Cast::string(Cast::array($request->input('FromFull', []))['Email'] ?? $request->input('From')));
    }

    /** Determine whether the sender is proven, or proof is switched off. */
    private function isProven(string $email, Request $request): bool
    {
        return config('channels.email.require_proven_sender', true) === false || $this->senderProof->isProven($email, $this->headers($request));
    }

    /** Send a reply by mail, in the thread it answers, carrying the thread's earlier References on. */
    public function send(ChannelConversation $conversation, OutgoingMessage $message): string
    {
        $context = $conversation->context ?? [];
        $subject = Cast::string($context['subject'] ?? null);
        $inReplyTo = Cast::string($context['in_reply_to'] ?? null);
        $references = trim(Cast::string($context['references'] ?? null).' '.$inReplyTo);
        $id = Str::uuid7().'@'.Cast::string(config('channels.email.inbound_domain'));
        $body = $message->text.($message->buttons === [] ? '' : "\n\nReply with one of:\n".implode("\n", array_map(fn (Button $button): string => "- {$button->label}", $message->buttons)));

        Mail::raw($body, function (Message $mail) use ($conversation, $context, $subject, $inReplyTo, $references, $id): void {
            $mail->from(Cast::string($conversation->account->external_id), $conversation->account->name)
                ->to(Cast::string($context['to'] ?? null))
                ->subject($subject === '' ? 'Re: your message' : (str_starts_with(Str::lower($subject), 're:') ? $subject : "Re: {$subject}"));
            $headers = $mail->getSymfonyMessage()->getHeaders();
            $headers->addIdHeader('Message-ID', $id);
            // Tell other mail systems not to answer this automatically.
            $headers->addTextHeader('Auto-Submitted', 'auto-replied');
            $headers->addTextHeader('X-Auto-Response-Suppress', 'All');

            if ($inReplyTo !== '') {
                $headers->addTextHeader('In-Reply-To', $inReplyTo);
                $headers->addTextHeader('References', $references);
            }
        });

        return $id;
    }

    /** Get what email can show. */
    public function capabilities(): ChannelCapabilities
    {
        return new ChannelCapabilities(buttons: false, maxTextLength: 100000, maxButtons: 0);
    }

    /** Find one of the mail's own headers. */
    private function headerValue(Request $request, string $name): ?string
    {
        return array_find($this->headers($request), fn (array $header): bool => strcasecmp($header['name'], $name) === 0)['value'] ?? null;
    }

    /**
     * Get the mail's own headers, in order.
     *
     * @return list<array{name: string, value: string}>
     */
    private function headers(Request $request): array
    {
        return array_map(fn (array $header): array => ['name' => Cast::string($header['Name'] ?? null), 'value' => Cast::string($header['Value'] ?? null)], Cast::rows($request->input('Headers', [])));
    }
}
