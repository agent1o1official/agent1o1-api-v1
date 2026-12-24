<?php

declare(strict_types=1);

namespace App\Enums\Admin;

/** Who has the final say over a setup dataset's rows once they exist. */
enum SetupOwnership: string
{
    case Code = 'code';
    case Admin = 'admin';
    case Shared = 'shared';

    /** Get what it means, for the status table. */
    public function label(): string
    {
        return match ($this) {
            self::Code => 'Code: a sync overwrites the rows',
            self::Admin => 'Admin: made once, then left alone',
            self::Shared => 'Shared: the code\'s, except what an admin changed',
        };
    }
}
