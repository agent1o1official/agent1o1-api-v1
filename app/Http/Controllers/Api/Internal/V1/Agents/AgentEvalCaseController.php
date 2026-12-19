<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\EvalCaseRequest;
use App\Http\Resources\Agents\EvalCaseResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\AgentEvalCase;
use App\Models\Agents\AgentEvalSuite;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The cases of an eval suite. */
final class AgentEvalCaseController extends Controller
{
    /** Add one at the end. */
    public function store(EvalCaseRequest $request, Workspace $workspace, AgentEvalSuite $suite): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($suite->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $attributes */
        $attributes = $request->validated();
        $case = $suite->cases()->create([...$attributes, 'position' => $attributes['position'] ?? Cast::int($suite->cases()->max('position')) + 1]);

        return ApiResponse::created(['case' => EvalCaseResource::make($case)], 'Case added.');
    }

    /** Change one. */
    public function update(EvalCaseRequest $request, Workspace $workspace, AgentEvalCase $case): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($case->suite->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();
        $case->update($changes);

        return ApiResponse::success(['case' => EvalCaseResource::make($case)], 'Saved.');
    }

    /** Remove one. */
    public function destroy(Workspace $workspace, AgentEvalCase $case): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($case->suite->workspace_id !== $workspace->id, 404);

        $case->delete();

        return ApiResponse::noContent();
    }
}
