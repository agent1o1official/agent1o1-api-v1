<?php

declare(strict_types=1);

namespace App\Enums\Approvals;

/** What the requester suggests the person deciding does. */
enum ApprovalRecommendation: string
{
    case Approve = 'approve';
    case Review = 'review';
    case Reject = 'reject';
}
