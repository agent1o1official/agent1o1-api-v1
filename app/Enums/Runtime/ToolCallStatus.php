<?php

declare(strict_types=1);

namespace App\Enums\Runtime;

/** Where a tool call made during a turn stands. */
enum ToolCallStatus: string
{
    case Running = 'running';
    case AwaitingApproval = 'awaiting_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refused = 'refused';
    case Simulated = 'simulated';
}
