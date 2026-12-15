<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** The ready-made scheduled tasks: the brief, check-ins, follow-ups, routines and meeting prep are tasks like any other, made from these. */
enum TaskPreset: string
{
    case Brief = 'brief';
    case CheckIn = 'check_in';
    case FollowUp = 'follow_up';
    case Routine = 'routine';
    case MeetingPrep = 'meeting_prep';

    /** Get the title a new task gets when none is given. */
    public function title(): string
    {
        return match ($this) {
            self::Brief => 'Morning brief',
            self::CheckIn => 'Check-ins',
            self::FollowUp => 'Follow up',
            self::Routine => 'Routine',
            self::MeetingPrep => 'Meeting prep',
        };
    }

    /** Get the instructions a new task gets when none are given. */
    public function instructions(): ?string
    {
        return match ($this) {
            self::Brief => 'Write my brief for today: my priorities, decisions I can make quickly, prep for today\'s meetings, what changed overnight in my apps and messages, and any calendar clashes. Lead with what needs me and keep it short. For each thing that takes real work, add a suggested task with its steps, unless it is already on my active or suggested list, so I can tick it off or hand it to you.',
            self::CheckIn => 'Look through my apps and messages for anything that needs me now: replies I owe, things waiting on me, changes to today\'s plans. Tell me only about what needs me.',
            self::FollowUp => 'Check whether this has had a reply or moved forward, and tell me what to do next.',
            self::Routine => null,
            self::MeetingPrep => 'Before each meeting, write me a short brief: who the guests are and how I know them, what we last said to each other in my email and files, what is still open, and what I should raise. Don\'t repeat the time, place or guest list, and say so when there is little history.',
        };
    }

    /** Get the cron it repeats on when no schedule is given; follow-ups and routines need their own, and meeting prep follows the calendar. */
    public function cron(): ?string
    {
        return match ($this) {
            self::Brief => '0 8 * * 1-5',
            self::CheckIn => '0 9-18/3 * * 1-5',
            self::FollowUp, self::Routine, self::MeetingPrep => null,
        };
    }

    /** Determine whether its runs stay silent unless something needs the member. */
    public function quiet(): bool
    {
        return $this === self::CheckIn;
    }
}
