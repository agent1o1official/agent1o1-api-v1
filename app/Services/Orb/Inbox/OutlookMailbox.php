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

/** Sort an Outlook mailbox, where labels are categories and archiving is a move to the archive folder. */
final class OutlookMailbox implements Mailbox
{
    private const string API = 'https://graph.microsoft.com/v1.0/me';

    private const int BODY_CHARS = 6000;

    private const string FIELDS = 'id,conversationId,subject,from,replyTo,toRecipients,ccRecipients,receivedDateTime,internetMessageId,body,bodyPreview,categories,internetMessageHeaders';

    private ?string $address = null;

    public function __construct(private readonly string $accessToken) {}

    /** Get the member's own address. */
    public function ownAddress(): string
    {
        if ($this->address === null) {
            $me = $this->get('', ['$select' => 'mail,userPrincipalName']);
            $this->address = Str::lower(Cast::string($me['mail'] ?? $me['userPrincipalName'] ?? ''));
        }

        return $this->address;
    }

    /** Get the ids of inbox mail received since a moment. */
    public function newMessageIds(CarbonInterface $since, int $limit): array
    {
        $found = $this->get('/mailFolders/inbox/messages', ['$filter' => 'receivedDateTime ge '.$since->toImmutable()->utc()->format('Y-m-d\TH:i:s\Z'), '$orderby' => 'receivedDateTime desc', '$top' => $limit, '$select' => 'id']);

        return Cast::strings(array_column(Cast::rows($found['value'] ?? []), 'id'));
    }

    /** Read an email. */
    public function message(string $id): MailMessage
    {
        $message = $this->get('/messages/'.rawurlencode($id), ['$select' => self::FIELDS]);
        $headers = [];

        foreach (Cast::rows($message['internetMessageHeaders'] ?? []) as $header) {
            $headers[Str::lower(Cast::string($header['name'] ?? ''))] = Cast::string($header['value'] ?? '');
        }

        $body = trim(Cast::string(data_get($message, 'body.content', '')));

        return new MailMessage(
            id: Cast::string($message['id'] ?? $id),
            threadId: Cast::string($message['conversationId'] ?? $id),
            from: $this->person(Cast::array($message['from'] ?? [])),
            replyTo: $this->people($message['replyTo'] ?? [])[0] ?? null,
            to: $this->people($message['toRecipients'] ?? []),
            cc: $this->people($message['ccRecipients'] ?? []),
            subject: Cast::string($message['subject'] ?? ''),
            receivedAt: is_string($message['receivedDateTime'] ?? null) ? CarbonImmutable::parse($message['receivedDateTime']) : null,
            messageIdHeader: is_string($message['internetMessageId'] ?? null) ? $message['internetMessageId'] : null,
            body: Str::limit($body !== '' ? $body : Cast::string($message['bodyPreview'] ?? ''), self::BODY_CHARS),
            labelIds: Cast::strings($message['categories'] ?? []),
            isBulk: isset($headers['list-unsubscribe']) || Str::lower($headers['precedence'] ?? '') === 'bulk' || Str::lower($headers['auto-submitted'] ?? 'no') !== 'no',
        );
    }

    /** Get the mailbox's categories, by lower-case name. */
    public function labels(): array
    {
        $labels = [];

        foreach (Cast::rows($this->get('/outlook/masterCategories')['value'] ?? []) as $category) {
            $name = Cast::string($category['displayName'] ?? '');
            $labels[Str::lower($name)] = $name;
        }

        return $labels;
    }

    /** Make a category, known by its name. */
    public function createLabel(string $name): string
    {
        return Cast::string($this->send('POST', '/outlook/masterCategories', ['displayName' => $name, 'color' => 'preset7'])['displayName'] ?? $name);
    }

    /** Make the new name a category of its own: Outlook can't rename one, and mail already filed keeps the old. */
    public function renameLabel(string $id, string $name): string
    {
        return $this->labels()[Str::lower($name)] ?? $this->createLabel($name);
    }

    /** Determine whether a category is one a person made; they all are. */
    public function isOwnersLabel(string $id): bool
    {
        return true;
    }

    /** File an email under categories, and archive it when asked. */
    public function file(string $messageId, array $labelIds, bool $archive): void
    {
        $path = '/messages/'.rawurlencode($messageId);

        if ($labelIds !== []) {
            $current = Cast::strings($this->get($path, ['$select' => 'categories'])['categories'] ?? []);
            $this->send('PATCH', $path, ['categories' => array_values(array_unique([...$current, ...$labelIds]))]);
        }

        if ($archive) {
            $this->send('POST', "{$path}/move", ['destinationId' => 'archive']);
        }
    }

    /** Determine whether someone else wrote in an email thread since a moment. */
    public function hasReplySince(string $threadId, CarbonInterface $since): bool
    {
        $found = $this->get('/messages', ['$filter' => "conversationId eq '".str_replace("'", "''", $threadId)."'", '$select' => 'id,from,isDraft,receivedDateTime', '$top' => 50]);

        return array_any(Cast::rows($found['value'] ?? []), fn (array $message): bool => ($message['isDraft'] ?? false) !== true
            && is_string($message['receivedDateTime'] ?? null) && CarbonImmutable::parse($message['receivedDateTime'])->gt($since)
            && Str::lower(Cast::string(data_get($message, 'from.emailAddress.address', ''))) !== $this->ownAddress());
    }

    /** Determine whether the member has written to an address before. */
    public function hasSentTo(string $address): bool
    {
        return $this->sent($address, 1) !== [];
    }

    /** Get the member's latest emails to an address. */
    public function sentTo(string $address, int $limit): array
    {
        $bodies = array_map(fn (array $message): string => Str::limit(trim(Cast::string(data_get($message, 'body.content', ''))), 1500), $this->sent($address, $limit));

        return array_values(array_filter($bodies, fn (string $body): bool => $body !== ''));
    }

    /** Save a reply draft in the email's thread. */
    public function saveDraft(?string $draftId, MailMessage $original, array $to, array $cc, string $body): string
    {
        $draftId ??= Cast::string($this->send('POST', '/messages/'.rawurlencode($original->id).'/createReplyAll', [])['id'] ?? '');
        $recipients = fn (array $addresses): array => array_map(fn (string $address): array => ['emailAddress' => ['address' => MailMessage::address($address)]], Cast::strings($addresses));
        $this->send('PATCH', '/messages/'.rawurlencode($draftId), ['body' => ['contentType' => 'Text', 'content' => $body], 'toRecipients' => $recipients($to), 'ccRecipients' => $recipients($cc)]);

        return $draftId;
    }

    /** Get a draft's text, or null once it was sent or deleted. */
    public function draftBody(string $draftId): ?string
    {
        $response = $this->http()->get(self::API.'/messages/'.rawurlencode($draftId), ['$select' => 'body,isDraft']);

        if ($response->status() === 404) {
            return null;
        }

        $message = $this->json($response);

        return ($message['isDraft'] ?? true) === true ? trim(Cast::string(data_get($message, 'body.content', ''))) : null;
    }

    /**
     * Get mail sent to an address.
     *
     * @return list<array<string, mixed>>
     */
    private function sent(string $address, int $limit): array
    {
        return Cast::rows($this->get('/mailFolders/sentitems/messages', ['$search' => '"to:'.str_replace('"', '', MailMessage::address($address)).'"', '$top' => $limit, '$select' => 'id,body'])['value'] ?? []);
    }

    /**
     * Write a person as "Name <address>".
     *
     * @param  array<string, mixed>  $person
     */
    private function person(array $person): string
    {
        $address = Cast::string(data_get($person, 'emailAddress.address', ''));
        $name = trim(Cast::string(data_get($person, 'emailAddress.name', '')));

        return $name === '' || $name === $address ? $address : "{$name} <{$address}>";
    }

    /**
     * Write several people.
     *
     * @return list<string>
     */
    private function people(mixed $people): array
    {
        return array_map($this->person(...), Cast::rows($people));
    }

    /**
     * Read from Outlook.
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
     * Change something in Outlook.
     *
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $body): array
    {
        return $this->json($this->http()->asJson()->send($method, self::API.$path, $body === [] ? [] : ['json' => $body]));
    }

    /** Get the client, asking for plain text bodies. */
    private function http(): PendingRequest
    {
        return Http::withToken($this->accessToken)->withHeaders(['Prefer' => 'outlook.body-content-type="text"'])->timeout(30);
    }

    /**
     * Read a reply, throwing when Outlook refused.
     *
     * @return array<string, mixed>
     */
    private function json(Response $response): array
    {
        if ($response->failed()) {
            throw new RuntimeException('Outlook refused: '.Cast::string($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        return Cast::array($response->json());
    }
}
