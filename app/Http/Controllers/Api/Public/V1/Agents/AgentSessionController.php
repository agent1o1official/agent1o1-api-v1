<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Actions\Agents\StartAgentConversation;
use App\Enums\Agents\ConversationSource;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Start and read agent sessions over the public API; only sessions the API started can be read, never members' or customers' chats. */
final class AgentSessionController extends PublicController
{
    /** Start one on the agent's published version. */
    public function store(Request $request, Agent $agent, StartAgentConversation $start): JsonResponse
    {
        abort_if($agent->workspace_id !== $this->workspace($request)->id, 404);

        return ApiResponse::created(['session' => PublicAgentSessionResource::make($start->handle($agent, null, ConversationSource::Api))], 'Session created.');
    }

    /** Show one with its messages, and where its answer is. */
    public function show(Request $request, Agent $agent, AgentConversation $session): JsonResponse
    {
        $this->authorizeSession($request, $agent, $session);

        return ApiResponse::success(['session' => PublicAgentSessionResource::make($session)]);
    }
}
