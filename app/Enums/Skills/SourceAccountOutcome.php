<?php

declare(strict_types=1);

namespace App\Enums\Skills;

/** What detaching a skill repository's GitHub account would do, or did. */
enum SourceAccountOutcome: string
{
    case Detachable = 'detachable';
    case Detached = 'detached';
    case PublishesWithIt = 'publishes_with_it';
    case Private = 'private';
    case Unverified = 'unverified';
    case Busy = 'busy';

    /** Get what it means for the person running the command. */
    public function explanation(): string
    {
        return match ($this) {
            self::Detachable => 'Public and one-way: keeps syncing without the account. Run with --detach.',
            self::Detached => 'Account detached; it now syncs without one.',
            self::PublishesWithIt => 'Kept: two-way or forking, so publishing stops without it. Check who owns the account.',
            self::Private => 'Kept: GitHub does not show the repository without an account.',
            self::Unverified => 'Kept: GitHub could not be asked (rate limit or outage). Run again later.',
            self::Busy => 'Kept: syncing or being edited right now. Run again later.',
        };
    }
}
