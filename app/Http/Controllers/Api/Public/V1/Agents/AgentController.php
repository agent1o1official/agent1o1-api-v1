<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** List and show the agents a public API caller can talk to. */
final class AgentController extends PublicController
{
    /** List them, newest first. */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(['agents' => PublicAgentResource::collection(Agent::query()->where('workspace_id', $this->workspace($request)->id)->latest()->get())]);
    }

    /** Show one. */
    public function show(Request $request, Agent $agent): JsonResponse
    {
        abort_if($agent->workspace_id !== $this->workspace($request)->id, 404);

        return ApiResponse::success(['agent' => PublicAgentResource::make($agent)]);
    }
}
