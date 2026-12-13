<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\EvalRunResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\AgentEvalRun;
use App\Models\Agents\AgentEvalSuite;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\Evaluations\EvalRuns;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Runs of an eval suite: list them, start one against the published version or the draft, and read one's results. */
final class AgentEvalRunController extends Controller
{
    private const int LIMIT = 50;

    /** List them, newest first. */
    public function index(Workspace $workspace, AgentEvalSuite $suite): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($suite->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['runs' => EvalRunResource::collection($suite->runs()->with('version')->latest()->limit(self::LIMIT)->get())]);
    }

    /** Start one: on the published version, or on the draft when asked or when nothing is published. */
    public function store(Request $request, Workspace $workspace, AgentEvalSuite $suite, #[CurrentUser] User $user, EvalRuns $runs): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($suite->workspace_id !== $workspace->id, 404);
        $request->validate(['draft' => ['sometimes', 'boolean']]);
        abort_if(! $suite->cases()->exists(), 422, 'Add a case to the suite first.');

        $version = $request->boolean('draft') ? null : $suite->agent->currentVersion;
        $run = $runs->start($suite, $user, version: $version);

        return ApiResponse::success(['run' => EvalRunResource::make($run->load('version'))], 'Running.', 202);
    }

    /** Read one with each case's result. */
    public function show(Workspace $workspace, AgentEvalRun $run): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($run->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['run' => EvalRunResource::make($run->load(['version', 'results']))]);
    }
}
