<?php

declare(strict_types=1);

namespace App\Notifications\Workflows;

use App\Enums\Notifications\NotificationType;
use App\Enums\Workflows\PublishRequestStatus;
use App\Models\Workflows\WorkflowPublishRequest;
use App\Notifications\AppNotification;

/** Tell whoever asked for a review how it was decided. */
final class PublishRequestDecided extends AppNotification
{
    public function __construct(WorkflowPublishRequest $request)
    {
        $reviewer = $request->reviewer->name ?? 'A reviewer';
        $name = $request->workflow->name;

        parent::__construct(
            type: NotificationType::PublishRequestDecided,
            title: $request->status === PublishRequestStatus::Approved
                ? "{$reviewer} approved your changes to {$name}. v{$request->publishedVersion?->version} is live"
                : "{$reviewer} rejected your changes to {$name}",
            body: $request->review_notes,
            data: ['workflow_id' => $request->workflow_id, 'publish_request_id' => $request->id, 'status' => $request->status->value, 'published_version_id' => $request->published_version_id],
            workspaceId: $request->workspace_id,
        );
    }
}
