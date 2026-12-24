<?php

declare(strict_types=1);

namespace App\Exceptions\Approvals;

use App\Enums\Approvals\ApprovalStatus;
use App\Exceptions\ApiException;

/** Thrown when deciding an approval that was already decided, expired or withdrawn. */
final class ApprovalClosed extends ApiException
{
    public function __construct(ApprovalStatus $status)
    {
        parent::__construct("This approval is no longer waiting: it was {$status->value}.");
    }

    /** Get the HTTP status. */
    public function status(): int
    {
        return 409;
    }
}
