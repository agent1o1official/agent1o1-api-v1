<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Send a message in one of the member's own agent conversations; the answer streams on the session's channel. */
final class AgentConversationMessageController extends Controller
{
    /** Send it. */
    public function store(Request $request, Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user, SendAgentMessage $send): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id || $conversation->agent_id !== $agent->id || $conversation->user_id !== $user->id, 404);
        $request->validate(['text' => ['required', 'string', 'max:20000']]);

        $turn = $send->handle($conversation, $request->string('text')->toString());

        return ApiResponse::success(['turn_id' => $turn->id, 'status' => $turn->status->value], 'Sent.', 202);
    }
}
