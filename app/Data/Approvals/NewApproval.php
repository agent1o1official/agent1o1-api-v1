<?php

declare(strict_types=1);

namespace App\Data\Approvals;

use App\Enums\Approvals\ApprovalRecommendation;
use App\Enums\Approvals\ApprovalSource;
use App\Models\Auth\User;
use App\Models\Runs\NodeRun;
use App\Models\Runs\Run;
use App\Models\Workspaces\Workspace;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * What an approval asks: where the work would go and to whom, a preview, and the requester's advice.
 *
 * A dedupe key makes asking twice for the same thing return the first approval.
 */
final readonly class NewApproval
{
    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $form  the title, instructions and fields the person deciding answers
     * @param  array{level: string, reasons: list<string>}|null  $safetyVerdict
     * @param  list<string>  $approverIds  the members who may decide; anyone with the source's permission when empty
     */
    public function __construct(
        public Workspace $workspace,
        public ApprovalSource $source,
        public string $title,
        public ?string $summary = null,
        public ?Model $subject = null,
        public ?Run $run = null,
        public ?NodeRun $nodeRun = null,
        public ?string $dedupeKey = null,
        public ?string $destination = null,
        public array $recipients = [],
        public ?string $contentPreview = null,
        public array $payload = [],
        public ?array $form = null,
        public ?ApprovalRecommendation $recommendation = null,
        public ?string $recommendationReason = null,
        public ?array $safetyVerdict = null,
        public array $approverIds = [],
        public ?User $requestedBy = null,
        public ?CarbonInterface $expiresAt = null,
    ) {}
}
