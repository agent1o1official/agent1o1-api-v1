<?php

declare(strict_types=1);

namespace App\Contracts\Orb;

use App\Data\Orb\MailMessage;
use Carbon\CarbonInterface;

/** Everything Orb does to a member's mailbox to sort it; it can draft, never send. */
interface Mailbox
{
    /** Get the member's own address. */
    public function ownAddress(): string;

    /**
     * Get the ids of inbox mail received since a moment.
     *
     * @return list<string>
     */
    public function newMessageIds(CarbonInterface $since, int $limit): array;

    /** Read an email. */
    public function message(string $id): MailMessage;

    /**
     * Get the mailbox's labels, ids by lower-case name.
     *
     * @return array<string, string>
     */
    public function labels(): array;

    /** Make a label, getting its id. */
    public function createLabel(string $name): string;

    /** Rename a label, getting the id mail is filed under from now on. */
    public function renameLabel(string $id, string $name): string;

    /** Determine whether a label on an email is one a person made. */
    public function isOwnersLabel(string $id): bool;

    /**
     * File an email under labels, and archive it when asked.
     *
     * @param  list<string>  $labelIds
     */
    public function file(string $messageId, array $labelIds, bool $archive): void;

    /** Determine whether someone else wrote in an email thread since a moment. */
    public function hasReplySince(string $threadId, CarbonInterface $since): bool;

    /** Determine whether the member has written to an address before. */
    public function hasSentTo(string $address): bool;

    /**
     * Get the member's latest emails to an address, for their voice.
     *
     * @return list<string>
     */
    public function sentTo(string $address, int $limit): array;

    /**
     * Save a reply draft in the email's thread, over an earlier one when given, getting its id.
     *
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    public function saveDraft(?string $draftId, MailMessage $original, array $to, array $cc, string $body): string;

    /** Get a draft's text, or null once it was sent or deleted. */
    public function draftBody(string $draftId): ?string;
}
