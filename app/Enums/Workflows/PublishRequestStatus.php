<?php

declare(strict_types=1);

namespace App\Enums\Workflows;

/** Where a request to publish a workflow's changes stands. */
enum PublishRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
    case Superseded = 'superseded';
}
