<?php

declare(strict_types=1);

namespace App\Enums\Skills;

/** Where a skill repository's sync stands. */
enum SkillSourceStatus: string
{
    case Pending = 'pending';
    case Syncing = 'syncing';
    case Ready = 'ready';
    case Conflict = 'conflict';
    case Forking = 'forking';
    case CannotPublish = 'cannot_publish';
    case Failed = 'failed';
}
