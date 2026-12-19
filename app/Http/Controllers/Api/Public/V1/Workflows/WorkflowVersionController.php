<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Actions\Workflows\PublishWorkflow;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Requests\Workflows\PublishWorkflowRequest;
use App\Http\Resources\Workflows\PublicWorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use Illuminate\Http\JsonResponse;

/** Publish a workflow's draft, which is what later runs use. */
final class WorkflowVersionController extends PublicController
{
    /** Publish it, unless the workspace reviews changes first. */
    public function store(PublishWorkflowRequest $request, Workflow $workflow, PublishWorkflow $publish): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);
        $version = $publish->handle($workflow, $request->filled('notes') ? $request->string('notes')->toString() : null);

        return ApiResponse::created(['workflow' => PublicWorkflowResource::make($workflow->fresh()), 'version' => $version->only(['id', 'version', 'notes', 'created_at'])], 'Workflow published.');
    }
}
