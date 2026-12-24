<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Workflows;

use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\TrashWorkflow;
use App\Actions\Workflows\UpdateWorkflow;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Workflows\PublicWorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Workflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** List, create, show, change and trash workflows over the public API; nobody is named as the author, since a key belongs to a workspace. */
final class WorkflowController extends PublicController
{
    /** List them, newest first. */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(['workflows' => PublicWorkflowResource::collection(Workflow::query()->where('workspace_id', $this->workspace($request)->id)->visible()->latest()->get())]);
    }

    /** Show one. */
    public function show(Request $request, Workflow $workflow): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);

        return ApiResponse::success(['workflow' => PublicWorkflowResource::make($workflow)]);
    }

    /** Create one, within the plan. */
    public function store(Request $request, CreateWorkflow $create): JsonResponse
    {
        $workspace = $this->workspace($request);

        /** @var array{name: string, slug?: ?string, description?: ?string} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('workflows', 'slug')->where('workspace_id', $workspace->id)],
            'description' => ['nullable', 'string'],
        ]);

        return ApiResponse::created(['workflow' => PublicWorkflowResource::make($create->handle($workspace, $data))], 'Workflow created.');
    }

    /** Change its name or description. */
    public function update(Request $request, Workflow $workflow, UpdateWorkflow $update): JsonResponse
    {
        $this->authorizeWorkflow($request, $workflow);

        /** @var array{name?: string, description?: ?string} $data */
        $data = $request->validate(['name' => ['sometimes', 'string', 'max:255'], 'description' => ['sometimes', 'nullable', 'string']]);

        return ApiResponse::success(['workflow' => PublicWorkflowResource::make($update->handle($workflow, $data))], 'Workflow updated.');
    }

    /** Move it to the trash. */
    public function destroy(Request $request, Workflow $workflow, TrashWorkflow $trash): Response
    {
        $this->authorizeWorkflow($request, $workflow);
        $trash->handle($workflow);

        return ApiResponse::noContent();
    }
}
