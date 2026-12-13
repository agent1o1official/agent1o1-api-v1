<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Where a tool call made during a turn stands. */
enum ToolCallStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
}
