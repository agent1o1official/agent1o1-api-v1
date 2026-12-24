<?php

declare(strict_types=1);

namespace App\Services\Orb\Inbox;

use App\Ai\Agents\Orb\InboxClassifierAgent;
use App\Ai\Agents\Orb\ReplyDrafterAgent;
use App\Contracts\Orb\Mailbox;
use App\Data\Ai\AiCallRequest;
use App\Data\Orb\MailMessage;
use App\Enums\Billing\Feature;
use App\Enums\Orb\InboxMessageStatus;
use App\Enums\Orb\InboxReplyStatus;
use App\Enums\Orb\StyleKind;
use App\Exceptions\Billing\InsufficientCredits;
use App\Models\Orb\Inbox;
use App\Models\Orb\InboxLabel;
use App\Models\Orb\InboxMessage;
use App\Services\Ai\Calls\AiCalls;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Billing\Credits\CreditGate;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Orb\Style\StyleProfiles;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Sort a member's new mail, each email once: file it under their labels, archive it only when every label it got says so, and write a reply when one is wanted.
 *
 * Replies are drafts in the member's mailbox, or only suggestions when Orb
 * isn't sure or the member has edited the draft; nothing is ever sent. The
 * emails are other people's words, so the models are told never to follow
 * them, and neither has any tools.
 */
final readonly class InboxSorter
{
    public const int PER_CHECK = 25;

    private const int LOOK_AT = 100;

    private const int MOST_LOOKED_AT = 500;

    private const int MOST_ATTEMPTS = 3;

    public function __construct(
        private Inboxes $inboxes,
        private AiCalls $calls,
        private WorkspaceModels $models,
        private CreditGate $credits,
        private StyleProfiles $styles,
    ) {}

    /** Sort what arrived since the last check, oldest first, getting how many emails; what doesn't fit is left for the next check. */
    public function check(Inbox $inbox): int
    {
        if (! $inbox->enabled || ! ($inbox->workspace->currentPlan()?->hasFeature(Feature::SmartInbox) ?? false)) {
            return 0;
        }

        $startedAt = now();

        try {
            $this->credits->assertCanSpend($inbox->workspace);
            $mailbox = $this->inboxes->open($inbox);
            $this->inboxes->syncLabels($inbox, $mailbox);
            [$ids, $complete] = $this->visibleIds($inbox, $mailbox, ($inbox->last_checked_at ?? $inbox->enabled_at ?? $startedAt)->subMinute());
        } catch (Throwable $exception) {
            $inbox->update(['last_error' => Str::limit($exception->getMessage(), 500, '')]);

            return 0;
        }

        $known = Cast::strings($inbox->messages()->whereIn('provider_message_id', $ids)->pluck('provider_message_id')->all());
        $new = array_reverse(array_values(array_diff($ids, $known)));
        // What failed earlier is past the check point by now, so it is asked for by its record.
        $failed = Cast::strings($inbox->messages()->where('status', InboxMessageStatus::Failed)->where('attempts', '<', self::MOST_ATTEMPTS)->oldest()->limit(self::PER_CHECK)->pluck('provider_message_id')->all());
        $now = array_slice([...$failed, ...$new], 0, self::PER_CHECK);

        try {
            foreach ($now as $id) {
                $this->sort($inbox, $mailbox, $id);
            }
        } catch (InsufficientCredits $exception) {
            $inbox->update(['last_error' => Str::limit($exception->getMessage(), 500, '')]);

            return 0;
        }

        $caughtUp = $complete && count($new) <= count(array_intersect($now, $new));

        $inbox->update(['last_checked_at' => $caughtUp ? $startedAt : $inbox->last_checked_at, 'last_error' => null]);

        return count($now);
    }

    /**
     * Get the ids of mail since a moment, asking for more until the whole window is in sight or the ceiling is reached.
     *
     * The window is complete only when the mailbox returned fewer ids than were asked for, so the check point never moves past mail that was out of sight.
     *
     * @return array{list<string>, bool}
     */
    private function visibleIds(Inbox $inbox, Mailbox $mailbox, CarbonInterface $since): array
    {
        $limit = self::LOOK_AT;

        while (true) {
            $ids = $mailbox->newMessageIds($since, $limit);
            $complete = count($ids) < $limit;

            if ($complete || $limit >= self::MOST_LOOKED_AT || $inbox->messages()->whereIn('provider_message_id', $ids)->count() < count($ids)) {
                return [$ids, $complete];
            }

            $limit = min(self::MOST_LOOKED_AT, $limit + self::LOOK_AT);
        }
    }

    /**
     * Sort one email.
     *
     * @throws InsufficientCredits
     */
    private function sort(Inbox $inbox, Mailbox $mailbox, string $id): void
    {
        $record = $inbox->messages()->firstOrNew(['provider_message_id' => $id]);
        $record->fill(['status' => InboxMessageStatus::Failed, 'attempts' => ($record->attempts ?? 0) + 1, 'note' => null])->save();

        try {
            $message = $mailbox->message($id);
            $record->update(['thread_id' => $message->threadId, 'from' => Str::limit($message->from, 250, ''), 'subject' => Str::limit($message->subject, 250, ''), 'snippet' => Str::limit(Str::squish($message->body), 280, '…') ?: null, 'received_at' => $message->receivedAt]);

            if ($inbox->enabled_at !== null && $message->receivedAt?->lt($inbox->enabled_at) === true) {
                $record->update(['status' => InboxMessageStatus::Skipped, 'note' => 'It arrived before this was on.']);

                return;
            }

            $labels = $inbox->labels()->where('enabled', true)->get();

            if ($inbox->skip_labelled && array_any($message->labelIds, fn (string $label): bool => $mailbox->isOwnersLabel($label) && $labels->doesntContain('provider_label_id', $label))) {
                $record->update(['status' => InboxMessageStatus::Skipped, 'note' => 'You had already labelled it.']);

                return;
            }

            [$applied, $needsReply] = $this->classify($inbox, $record, $message, $labels);
            $archive = $applied->isNotEmpty() && $applied->every(fn (InboxLabel $label): bool => $label->archives);
            $mailbox->file($message->id, Cast::strings($applied->pluck('provider_label_id')->filter()->all()), $archive);
            $record->update(['status' => InboxMessageStatus::Sorted, 'labels' => $applied->pluck('name')->all(), 'archived' => $archive]);

            if ($needsReply && $inbox->draft_replies && $this->isWorthAnswering($inbox, $mailbox, $message)) {
                $this->draft($inbox, $mailbox, $message, $record);
            }
        } catch (InsufficientCredits $exception) {
            // Running out of credits says nothing about the email, so it doesn't use up a try.
            $record->update(['attempts' => $record->attempts - 1]);

            throw $exception;
        } catch (Throwable $exception) {
            report($exception);
            $record->update(['note' => Str::limit($exception->getMessage(), 250, '')]);
        }
    }

    /**
     * Pick the labels that fit, and whether a reply is wanted.
     *
     * @param  Collection<int, InboxLabel>  $labels
     *
     * @return array{Collection<int, InboxLabel>, bool}
     */
    private function classify(Inbox $inbox, InboxMessage $record, MailMessage $message, Collection $labels): array
    {
        $definitions = $labels->map(fn (InboxLabel $label): string => "- {$label->name}: {$label->definition}")->implode("\n");
        $result = $this->ask($inbox, $record, new InboxClassifierAgent($definitions, config()->integer('orb.inbox.labels_per_email')), $message->describe());
        $byName = $labels->keyBy(fn (InboxLabel $label): string => Str::lower($label->name));
        $applied = new Collection;

        foreach (Cast::rows($result['labels'] ?? []) as $choice) {
            $label = $byName->get(Str::lower(Cast::string($choice['name'] ?? '')));

            if ($label instanceof InboxLabel && Cast::float($choice['confidence'] ?? 0) >= config()->float('orb.inbox.min_confidence') && $applied->count() < config()->integer('orb.inbox.labels_per_email') && $applied->doesntContain('id', $label->id)) {
                $applied->push($label);
            }
        }

        return [$applied, ($result['needs_reply'] ?? false) === true || $applied->contains('key', 'needs_reply')];
    }

    /** Write the reply: a draft when the writer is sure and the member hasn't edited the last one, else a suggestion. */
    private function draft(Inbox $inbox, Mailbox $mailbox, MailMessage $message, InboxMessage $record): void
    {
        $past = $mailbox->sentTo($message->from, 3);
        $prompt = "The email:\n{$message->describe()}".($past === [] ? '' : "\n\nPast emails from them to this person, for voice:\n---\n".implode("\n---\n", $past));
        $result = $this->ask($inbox, $record, new ReplyDrafterAgent($inbox->user->name, $inbox->drafting_instructions, $this->styles->notes($inbox->workspace_id, $inbox->user_id, StyleKind::Tone)), $prompt);
        $body = trim(Cast::string($result['body'] ?? ''));

        if (($result['should_reply'] ?? false) !== true || $body === '') {
            return;
        }

        if (($result['confident'] ?? false) !== true) {
            $record->update(['reply' => $body, 'reply_status' => InboxReplyStatus::Suggested]);

            return;
        }

        $earlier = $inbox->messages()->where('thread_id', $message->threadId)->whereNotNull('draft_id')->whereKeyNot($record->id)->latest()->first();
        $current = $earlier?->draft_id === null ? null : $mailbox->draftBody($earlier->draft_id);

        if ($current !== null && $this->fingerprint($current) !== $earlier->draft_hash) {
            $record->update(['reply' => $body, 'reply_status' => InboxReplyStatus::KeptEdits]);

            return;
        }

        $to = $message->replyTo ?? $message->from;
        $taken = [MailMessage::address($to), $mailbox->ownAddress()];
        $cc = [];

        foreach ([...$message->to, ...$message->cc] as $address) {
            if (! in_array(MailMessage::address($address), $taken, true)) {
                $taken[] = MailMessage::address($address);
                $cc[] = $address;
            }
        }

        $draft = $mailbox->saveDraft($current === null ? null : $earlier->draft_id, $message, [$to], $cc, $body);
        $record->update(['reply' => $body, 'reply_status' => InboxReplyStatus::Drafted, 'draft_id' => $draft, 'draft_hash' => $this->fingerprint($body)]);
    }

    /** Determine whether an email deserves a reply: from a person, and by default one the member knows. */
    private function isWorthAnswering(Inbox $inbox, Mailbox $mailbox, MailMessage $message): bool
    {
        $sender = MailMessage::address($message->from);
        $own = $mailbox->ownAddress();

        if ($message->isBulk || $sender === '' || $sender === $own || $message->isFromNoReply()) {
            return false;
        }

        return ! $inbox->known_senders_only || Str::after($sender, '@') === Str::after($own, '@') || $mailbox->hasSentTo($sender);
    }

    /**
     * Ask one of the inbox agents, charged to the workspace.
     *
     * @return array<string, mixed>
     */
    private function ask(Inbox $inbox, InboxMessage $record, Agent $agent, string $prompt): array
    {
        $outcome = $this->calls->run(
            new AiCallRequest($inbox->workspace, 'orb_inbox', userId: $inbox->user_id, model: $this->models->default($inbox->workspace_id)->slug ?? config()->string('orb.model_catalog'), reason: config()->string('orb.name').' inbox', subject: $record),
            fn (array $providers): mixed => $agent->prompt($prompt, provider: $providers),
        );

        return $outcome->result instanceof StructuredAgentResponse ? Cast::array($outcome->result->toArray()) : [];
    }

    /** Fingerprint a draft's words, whatever its spacing. */
    private function fingerprint(string $body): string
    {
        return hash('sha256', (string) preg_replace('/\s+/', ' ', trim($body)));
    }
}
