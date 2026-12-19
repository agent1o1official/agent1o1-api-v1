<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use App\Services\Workflows\WorkflowInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Show what input a workflow needs, so a caller can build the call that starts it. */
final class WorkflowInterfaceController extends PublicController
{
    /** Show it. */
    public function show(Request $request, Workflow $workflow, WorkflowInterface $interface): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);

        return ApiResponse::success(['interface' => [...$interface->describe($workflow), 'outputs' => $interface->outputs($workflow), 'workflow_id' => $workflow->id, 'published' => $workflow->isPublished()]]);
    }
}
