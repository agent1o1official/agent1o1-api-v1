<?php

declare(strict_types=1);

namespace App\Services\Orb\Inbox;

use App\Contracts\Orb\Mailbox;
use App\Data\Orb\MailMessage;
use App\Services\Integrations\Nodes\Cast;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Sort a Gmail mailbox. */
final class GmailMailbox implements Mailbox
{
    private const string API = 'https://gmail.googleapis.com/gmail/v1/users/me';

    private const int BODY_CHARS = 6000;

    private ?string $address = null;

    public function __construct(private readonly string $accessToken) {}

    /** Get the member's own address. */
    public function ownAddress(): string
    {
        return $this->address ??= Str::lower(Cast::string($this->get('/profile')['emailAddress'] ?? ''));
    }

    /** Get the ids of inbox mail received since a moment. */
    public function newMessageIds(CarbonInterface $since, int $limit): array
    {
        return $this->search("in:inbox after:{$since->getTimestamp()}", $limit);
    }

    /** Read an email. */
    public function message(string $id): MailMessage
    {
        $message = $this->get("/messages/{$id}", ['format' => 'full']);
        $payload = Cast::array($message['payload'] ?? []);
        $headers = [];

        foreach (Cast::rows($payload['headers'] ?? []) as $header) {
            $headers[Str::lower(Cast::string($header['name'] ?? ''))] = Cast::string($header['value'] ?? '');
        }

        $body = $this->text($payload);

        return new MailMessage(
            id: Cast::string($message['id'] ?? $id),
            threadId: Cast::string($message['threadId'] ?? $id),
            from: $headers['from'] ?? '',
            replyTo: $headers['reply-to'] ?? null,
            to: MailMessage::addresses($headers['to'] ?? ''),
            cc: MailMessage::addresses($headers['cc'] ?? ''),
            subject: $headers['subject'] ?? '',
            receivedAt: is_numeric($message['internalDate'] ?? null) ? CarbonImmutable::createFromTimestampMs((int) $message['internalDate']) : null,
            messageIdHeader: $headers['message-id'] ?? null,
            body: Str::limit($body !== '' ? $body : html_entity_decode(Cast::string($message['snippet'] ?? ''), ENT_QUOTES), self::BODY_CHARS),
            labelIds: Cast::strings($message['labelIds'] ?? []),
            isBulk: isset($headers['list-unsubscribe']) || Str::lower($headers['precedence'] ?? '') === 'bulk' || Str::lower($headers['auto-submitted'] ?? 'no') !== 'no',
        );
    }

    /** Get the mailbox's labels, ids by lower-case name. */
    public function labels(): array
    {
        $labels = [];

        foreach (Cast::rows($this->get('/labels')['labels'] ?? []) as $label) {
            $labels[Str::lower(Cast::string($label['name'] ?? ''))] = Cast::string($label['id'] ?? '');
        }

        return $labels;
    }

    /** Make a label, getting its id. */
    public function createLabel(string $name): string
    {
        return Cast::string($this->send('POST', '/labels', ['name' => $name, 'labelListVisibility' => 'labelShow', 'messageListVisibility' => 'show'])['id'] ?? '');
    }

    /** Rename a label in place. */
    public function renameLabel(string $id, string $name): string
    {
        $this->send('PATCH', "/labels/{$id}", ['name' => $name]);

        return $id;
    }

    /** Determine whether a label is one a person made. */
    public function isOwnersLabel(string $id): bool
    {
        return str_starts_with($id, 'Label_');
    }

    /** File an email under labels, and archive it when asked. */
    public function file(string $messageId, array $labelIds, bool $archive): void
    {
        if ($labelIds !== [] || $archive) {
            $this->send('POST', "/messages/{$messageId}/modify", ['addLabelIds' => $labelIds, 'removeLabelIds' => $archive ? ['INBOX'] : []]);
        }
    }

    /** Determine whether someone else wrote in an email thread since a moment. */
    public function hasReplySince(string $threadId, CarbonInterface $since): bool
    {
        return array_any(Cast::rows($this->get('/threads/'.rawurlencode($threadId), ['format' => 'minimal'])['messages'] ?? []), fn (array $message): bool => (int) Cast::string($message['internalDate'] ?? '0') > $since->getTimestampMs() && array_intersect(['SENT', 'DRAFT'], Cast::strings(is_array($message['labelIds'] ?? null) ? $message['labelIds'] : [])) === []);
    }

    /** Determine whether the member has written to an address before. */
    public function hasSentTo(string $address): bool
    {
        return $this->search('in:sent to:'.MailMessage::address($address), 1) !== [];
    }

    /** Get the member's latest emails to an address. */
    public function sentTo(string $address, int $limit): array
    {
        $bodies = array_map(fn (string $id): string => Str::limit($this->text(Cast::array($this->get("/messages/{$id}", ['format' => 'full'])['payload'] ?? [])), 1500), $this->search('in:sent to:'.MailMessage::address($address), $limit));

        return array_values(array_filter($bodies, fn (string $body): bool => $body !== ''));
    }

    /** Save a reply draft in the email's thread. */
    public function saveDraft(?string $draftId, MailMessage $original, array $to, array $cc, string $body): string
    {
        $subject = str_starts_with(Str::lower($original->subject), 're:') ? $original->subject : "Re: {$original->subject}";
        $headers = array_filter([
            'To' => implode(', ', $to),
            'Cc' => implode(', ', $cc),
            'Subject' => mb_encode_mimeheader($subject, 'UTF-8'),
            'In-Reply-To' => $original->messageIdHeader,
            'References' => $original->messageIdHeader,
            'Content-Type' => 'text/plain; charset=utf-8',
        ]);
        $raw = implode("\r\n", array_map(fn (string $name, string $value): string => "{$name}: ".str_replace(["\r", "\n"], ' ', $value), array_keys($headers), $headers))."\r\n\r\n{$body}";
        $message = ['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 'threadId' => $original->threadId];

        return Cast::string(($draftId === null ? $this->send('POST', '/drafts', ['message' => $message]) : $this->send('PUT', "/drafts/{$draftId}", ['id' => $draftId, 'message' => $message]))['id'] ?? '');
    }

    /** Get a draft's text, or null once it was sent or deleted. */
    public function draftBody(string $draftId): ?string
    {
        $response = $this->http()->get(self::API."/drafts/{$draftId}", ['format' => 'full']);

        return $response->status() === 404 ? null : $this->text(Cast::array(data_get($this->json($response), 'message.payload')));
    }

    /**
     * Get the ids of mail matching a Gmail search, newest first.
     *
     * @return list<string>
     */
    private function search(string $query, int $limit): array
    {
        return Cast::strings(array_column(Cast::rows($this->get('/messages', ['q' => $query, 'maxResults' => $limit])['messages'] ?? []), 'id'));
    }

    /**
     * Get an email's text: its plain part, else its HTML without tags.
     *
     * @param  array<string, mixed>  $payload
     */
    private function text(array $payload): string
    {
        $plain = $this->part($payload, 'text/plain');

        if ($plain !== null) {
            return trim($plain);
        }

        return trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($this->part($payload, 'text/html') ?? ''), ENT_QUOTES)));
    }

    /**
     * Find the first part of a type, however deep.
     *
     * @param  array<string, mixed>  $part
     */
    private function part(array $part, string $type): ?string
    {
        $data = data_get($part, 'body.data');

        if (($part['mimeType'] ?? null) === $type && is_string($data)) {
            return base64_decode(strtr($data, '-_', '+/'), true) ?: null;
        }

        foreach (Cast::rows($part['parts'] ?? []) as $child) {
            $found = $this->part($child, $type);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Read from Gmail.
     *
     * @param  array<string, mixed>  $query
     *
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        return $this->json($this->http()->get(self::API.$path, $query));
    }

    /**
     * Change something in Gmail.
     *
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $body): array
    {
        return $this->json($this->http()->asJson()->send($method, self::API.$path, ['json' => $body]));
    }

    /** Get the client. */
    private function http(): PendingRequest
    {
        return Http::withToken($this->accessToken)->timeout(30);
    }

    /**
     * Read a reply, throwing when Gmail refused.
     *
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        if ($response->failed()) {
            throw new RuntimeException('Gmail refused: '.Cast::string($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        return Cast::array($response->json());
    }
}
