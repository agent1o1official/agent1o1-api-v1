<?php

declare(strict_types=1);

namespace App\Data\Orb;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** One email, the same whichever mailbox it came from. */
final readonly class MailMessage
{
    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $labelIds
     */
    public function __construct(
        public string $id,
        public string $threadId,
        public string $from,
        public ?string $replyTo,
        public array $to,
        public array $cc,
        public string $subject,
        public ?CarbonImmutable $receivedAt,
        public ?string $messageIdHeader,
        public string $body,
        public array $labelIds,
        public bool $isBulk,
    ) {}

    /** Get the bare address in "Name <address>". */
    public static function address(string $value): string
    {
        return Str::lower(trim(preg_match('/<([^<>]+)>/', $value, $match) === 1 ? $match[1] : $value));
    }

    /**
     * Split a header's addresses, keeping commas inside quoted names.
     *
     * @return list<string>
     */
    public static function addresses(string $header): array
    {
        preg_match_all('/(?:"[^"]*"|[^",])+/', str_replace(["\r", "\n"], ' ', $header), $parts);

        return array_values(array_filter(array_map(trim(...), $parts[0]), fn (string $address): bool => str_contains($address, '@')));
    }

    /** Determine whether the sender can't be answered. */
    public function isFromNoReply(): bool
    {
        return preg_match('/^(no-?reply|do-?not-?reply|notifications?|mailer-daemon|postmaster|bounces?)\b/i', Str::before(self::address($this->from), '@')) === 1;
    }

    /** Describe it for a model. */
    public function describe(): string
    {
        return "From: {$this->from}\nTo: ".implode(', ', $this->to).($this->cc === [] ? '' : "\nCc: ".implode(', ', $this->cc))."\nSubject: {$this->subject}\n\n{$this->body}";
    }
}
