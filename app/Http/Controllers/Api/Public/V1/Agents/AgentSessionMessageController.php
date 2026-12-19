<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Public\V1\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Enums\Runtime\TurnStatus;
use App\Http\Controllers\Api\Public\V1\PublicController;
use App\Http\Resources\Agents\PublicAgentSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Runtime\Message;
use App\Services\Runtime\Loop\TurnWaiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Send a message to an agent over the public API. */
final class AgentSessionMessageController extends PublicController
{
    /**
     * Send it and, unless the caller passes wait=false, wait a short while for the reply; a reply not in by then is read from the session later.
     */
    public function store(Request $request, Agent $agent, AgentConversation $session, SendAgentMessage $send, TurnWaiter $waiter): JsonResponse
    {
        $this->authorizeSession($request, $agent, $session);
        $request->validate(['message' => ['required', 'string', 'max:20000'], 'wait' => ['sometimes', 'boolean']]);
        $turn = $send->handle($session, $request->string('message')->toString());

        if ($request->boolean('wait', true)) {
            $turn = $waiter->settled($turn, config()->integer('agents.public_wait_seconds'));
        }

        $reply = $turn->reply_message_id === null ? null : Message::query()->find($turn->reply_message_id);
        $data = [
            'session' => PublicAgentSessionResource::make($session),
            'turn_id' => $turn->id,
            'message' => $reply instanceof Message ? PublicAgentSessionResource::message($reply, $turn->status === TurnStatus::AwaitingApproval) : null,
        ];

        return $waiter->isSettled($turn)
            ? ApiResponse::success($data, 'Message answered.')
            : ApiResponse::success($data, 'Message sent. The reply is still being written: read the session for it.', 202);
    }
}
