<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** What a member's style notes are about: how Orb's words sound, or how finished work looks. */
enum StyleKind: string
{
    case Tone = 'tone';
    case Design = 'design';

    /** Get how the notes are introduced to the model. */
    public function heading(): string
    {
        return match ($this) {
            self::Tone => 'How they like things written',
            self::Design => 'How they like documents, decks and pages to look',
        };
    }
}
