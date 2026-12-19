<?php

declare(strict_types=1);

namespace App\Notifications\Workflows;

use App\Enums\Notifications\NotificationType;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Notifications\AppNotification;

/** Ask the workspace's reviewers to look at a workflow's changes. */
final class PublishReviewRequested extends AppNotification
{
    public function __construct(WorkflowPublishRequest $request)
    {
        $requester = $request->requester->name ?? 'Someone';

        parent::__construct(
            type: NotificationType::PublishReviewRequested,
            title: "{$requester} asked you to review changes to {$request->workflow->name}",
            body: $request->notes,
            data: ['workflow_id' => $request->workflow_id, 'publish_request_id' => $request->id],
            workspaceId: $request->workspace_id,
        );
    }
}
