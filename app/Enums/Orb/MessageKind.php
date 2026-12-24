<?php

declare(strict_types=1);

namespace App\Enums\Orb;

/** What an Orb message is: text, a decision card, a task update, or a finished result. */
enum MessageKind: string
{
    case Text = 'text';
    case Decision = 'decision';
    case TaskUpdate = 'task_update';
    case Result = 'result';
}
