<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** Where a builder session stands: a promoted one stays editable, an archived one is read-only history. */
enum BuilderSessionStatus: string
{
    case Active = 'active';
    case Promoted = 'promoted';
    case Archived = 'archived';

    /** Determine whether the draft can still change. */
    public function isEditable(): bool
    {
        return $this !== self::Archived;
    }
}
