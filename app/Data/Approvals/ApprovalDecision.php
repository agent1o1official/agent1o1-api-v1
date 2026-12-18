<?php

declare(strict_types=1);

namespace App\Data\Approvals;

/**
 * One decision in a batch: approve or reject an approval, with an optional note and its extras.
 */
final readonly class ApprovalDecision
{
    /**
     * Create a new decision instance.
     */
    public function __construct(
        public string $approvalId,
        public bool $approved,
        public ?string $note = null,
        public bool $remember = false,
        public bool $stop = false,
    ) {}
}
