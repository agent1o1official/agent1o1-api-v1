<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Agents\ReflectionStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentReflectionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentReflection;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The improvements an agent's reviews proposed. */
final class AgentReflectionController extends Controller
{
    private const int LIMIT = 100;

    /** List them, pending by default. */
    public function index(Request $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['status' => ['sometimes', Rule::enum(ReflectionStatus::class)]]);

        $reflections = AgentReflection::query()
            ->where('agent_id', $agent->id)
            ->where('status', $request->string('status', ReflectionStatus::Pending->value)->toString())
            ->orderByDesc('confidence')
            ->latest()
            ->limit(self::LIMIT)
            ->get();

        return ApiResponse::success(['reflections' => AgentReflectionResource::collection($reflections)]);
    }

    /** Show one, with the run that found it. */
    public function show(Workspace $workspace, AgentReflection $reflection): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($reflection->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['reflection' => AgentReflectionResource::make($reflection), 'run_id' => $reflection->run_id]);
    }
}
