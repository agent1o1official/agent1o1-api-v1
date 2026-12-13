<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** Where a task stands: on the Active list, saved for later, or in History as done or stopped. */
enum TaskStatus: string
{
    case Active = 'active';
    case Saved = 'saved';
    case Done = 'done';
    case Stopped = 'stopped';

    /**
     * Get the statuses a list shows: active, saved, or history.
     *
     * @return list<self>
     */
    public static function forList(string $list): array
    {
        return match ($list) {
            'saved' => [self::Saved],
            'history' => [self::Done, self::Stopped],
            default => [self::Active],
        };
    }
}
