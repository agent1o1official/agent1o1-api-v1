<?php

declare(strict_types=1);

namespace App\Enums\Channels;

/** Where a Slack Workflow Builder step stands. */
enum SlackStepStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
