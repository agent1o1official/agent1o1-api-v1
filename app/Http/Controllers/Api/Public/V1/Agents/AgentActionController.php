<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentActionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\ToolCall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** List the actions an agent asked to take in a session over the public API. */
final class AgentActionController extends PublicController
{
    /** List them, oldest first. */
    public function index(Request $request, Agent $agent, AgentConversation $session): JsonResponse
    {
        $this->authorizeSession($request, $agent, $session);

        return ApiResponse::success(['actions' => PublicAgentActionResource::collection(ToolCall::query()->with('approval')->where('session_id', $session->runtime_session_id)->whereNotNull('approval_id')->oldest()->oldest('id')->get())]);
    }
}
