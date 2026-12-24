<?php

declare(strict_types=1);

namespace App\Services\Orb\Delivery;

use App\Data\Channels\Button;
use App\Data\Channels\OutgoingMessage;
use App\Enums\Orb\MessageKind;
use App\Models\Orb\Message;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Support\Str;

/**
 * Shape an Orb message for a messaging service: a decision card becomes its details with Allow once and Decline, and Always allow when a rule is offered, as buttons where the service has them and as words to reply with where it doesn't.
 */
final readonly class ChannelCards
{
    public const string ALLOW = 'allow';

    public const string ALWAYS = 'always';

    public const string DECLINE = 'decline';

    private const int CONTENT_CHARS = 600;

    private const string MORE = "…\n\nThe rest is in the app.";

    /** Get the button id for a decision on an approval. */
    public static function buttonId(string $choice, string $approvalId): string
    {
        return "orb:{$choice}:{$approvalId}";
    }

    /**
     * Read a button id back into the choice and the approval.
     *
     * @return ?array{0: string, 1: string}
     */
    public static function parseButton(?string $buttonId): ?array
    {
        return $buttonId !== null && preg_match('/^orb:(allow|always|decline):([0-9a-f-]{36})$/i', $buttonId, $match) === 1 ? [mb_strtolower($match[1]), $match[2]] : null;
    }

    /** Read a typed answer to a card, for services without buttons. */
    public static function parseReply(string $text): ?string
    {
        return match (mb_strtolower(trim($text, " \t\n\r\0\x0B.!"))) {
            'allow', 'allow once' => self::ALLOW,
            'always allow' => self::ALWAYS,
            'decline' => self::DECLINE,
            default => null,
        };
    }

    /** Get the message to send for an Orb message; one too long for the service ends by pointing to the app. */
    public function render(Message $message, int $maxLength): OutgoingMessage
    {
        if ($message->kind !== MessageKind::Decision) {
            return new OutgoingMessage(mb_strlen($message->content) <= $maxLength ? $message->content : mb_substr($message->content, 0, $maxLength - mb_strlen(self::MORE)).self::MORE);
        }

        $card = $message->card ?? [];
        $recipients = Cast::strings(is_array($card['recipients'] ?? null) ? $card['recipients'] : []);
        $content = Cast::string($card['content'] ?? '');
        $reason = Cast::string($card['recommendation_reason'] ?? '');
        $task = Cast::string($card['task_title'] ?? '');
        $approvalId = Cast::string($card['approval_id'] ?? '');
        $safety = Cast::array($card['safety'] ?? null);
        $offer = Cast::string(Cast::array($card['rule_offer'] ?? null)['question'] ?? '');
        $flagged = in_array($safety['level'] ?? null, ['caution', 'block'], true) ? 'Safety check: '.implode(' ', Cast::strings($safety['reasons'] ?? [])) : null;

        $lines = array_filter([
            'Decision needed: '.Cast::string($card['title'] ?? $message->content),
            $task === '' ? null : "For the task \"{$task}\"",
            Cast::string($card['summary'] ?? '') ?: null,
            blank($card['destination'] ?? null) ? null : 'Where: '.Cast::string($card['destination']),
            // Services cut long cards from the end, so the warning comes before the recipients and the content.
            $flagged,
            $offer ?: null,
            $recipients === [] ? null : 'To: '.implode(', ', $recipients),
            $content === '' ? null : "\n".Str::limit($content, self::CONTENT_CHARS),
            $reason === '' ? null : "\nOrb recommends: {$reason}",
        ]);

        return new OutgoingMessage(implode("\n", $lines), [
            new Button(self::buttonId(self::ALLOW, $approvalId), 'Allow once'),
            ...($offer === '' ? [] : [new Button(self::buttonId(self::ALWAYS, $approvalId), 'Always allow')]),
            new Button(self::buttonId(self::DECLINE, $approvalId), 'Decline'),
        ]);
    }
}
