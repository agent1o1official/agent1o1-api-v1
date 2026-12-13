<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** The ready-made scheduled tasks: the brief, check-ins, follow-ups and routines are tasks like any other, made from these. */
enum TaskPreset: string
{
    case Brief = 'brief';
    case CheckIn = 'check_in';
    case FollowUp = 'follow_up';
    case Routine = 'routine';

    /** Get the title a new task gets when none is given. */
    public function title(): string
    {
        return match ($this) {
            self::Brief => 'Morning brief',
            self::CheckIn => 'Check-ins',
            self::FollowUp => 'Follow up',
            self::Routine => 'Routine',
        };
    }

    /** Get the instructions a new task gets when none are given. */
    public function instructions(): ?string
    {
        return match ($this) {
            self::Brief => 'Write my brief for today: my priorities, decisions I can make quickly, prep for today\'s meetings, what changed overnight in my apps and messages, and any calendar clashes. Lead with what needs me and keep it short.',
            self::CheckIn => 'Look through my apps and messages for anything that needs me now: replies I owe, things waiting on me, changes to today\'s plans. Tell me only about what needs me.',
            self::FollowUp => 'Check whether this has had a reply or moved forward, and tell me what to do next.',
            self::Routine => null,
        };
    }

    /** Get the cron it repeats on when no schedule is given; follow-ups and routines need their own. */
    public function cron(): ?string
    {
        return match ($this) {
            self::Brief => '0 8 * * 1-5',
            self::CheckIn => '0 9-18/3 * * 1-5',
            self::FollowUp, self::Routine => null,
        };
    }

    /** Determine whether its runs stay silent unless something needs the member. */
    public function quiet(): bool
    {
        return $this === self::CheckIn;
    }
}
