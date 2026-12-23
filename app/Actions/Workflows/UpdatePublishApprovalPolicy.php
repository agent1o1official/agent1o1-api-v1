<?php

declare(strict_types=1);

namespace App\Actions\Workflows;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Billing\Feature;
use App\Enums\Workspaces\AuditAction;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Models\Workspaces\Workspace;

/** Set whether a workspace's workflow changes need a review before they go live. */
final readonly class UpdatePublishApprovalPolicy
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * Switch review on or off; switching it on needs a plan that includes it.
     *
     * @throws FeatureNotAvailable
     */
    public function handle(Workspace $workspace, bool $enabled): void
    {
        if ($enabled && $workspace->currentPlan()?->hasFeature(Feature::WorkflowApprovals) !== true) {
            throw new FeatureNotAvailable(Feature::WorkflowApprovals);
        }

        if ($workspace->require_publish_approval === $enabled) {
            return;
        }

        $workspace->forceFill(['require_publish_approval' => $enabled])->save();
        $this->audit->handle($workspace, AuditAction::PublishApprovalPolicyUpdated, $workspace, ['require_publish_approval' => $enabled]);
    }
}
