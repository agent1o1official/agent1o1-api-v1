<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Send a message to an agent over the public API. */
final class AgentSessionMessageController extends PublicController
{
    /** Send it; the answer is written in the background, so the caller reads the session until it is no longer answering. */
    public function store(Request $request, Agent $agent, AgentConversation $session, SendAgentMessage $send): JsonResponse
    {
        $this->authorizeSession($request, $agent, $session);
        $request->validate(['message' => ['required', 'string', 'max:20000']]);
        $send->handle($session, $request->string('message')->toString());

        return ApiResponse::success(['session' => PublicAgentSessionResource::make($session)], 'Message sent.', 202);
    }
}
