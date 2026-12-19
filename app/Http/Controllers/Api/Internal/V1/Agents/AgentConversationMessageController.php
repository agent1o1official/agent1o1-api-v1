<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\SendAgentMessage;
use App\Enums\Agents\AgentToolKind;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Agents\MessageNotReplaceable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\SendAgentMessageRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\Versions\AgentSnapshots;
use App\Services\Artifacts\CollectMessageFiles;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Send a message in one of the member's own agent conversations; the answer streams on the session's channel. */
final class AgentConversationMessageController extends Controller
{
    /**
     * Send it, with files, a skill picked for it, or in place of an earlier message.
     *
     * @throws MessageNotReplaceable
     */
    public function store(SendAgentMessageRequest $request, Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user, SendAgentMessage $send, AgentSnapshots $snapshots, CollectMessageFiles $files): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id || $conversation->agent_id !== $agent->id || $conversation->user_id !== $user->id, 404);
        $skillId = $request->filled('skill_id') ? $request->string('skill_id')->toString() : null;

        if ($skillId !== null && ! in_array($skillId, $snapshots->forConversation($conversation)->refsOf(AgentToolKind::Skill), true)) {
            throw ValidationException::withMessages(['skill_id' => 'This agent doesn\'t have that skill.']);
        }

        $turn = $send->handle($conversation, $request->string('text')->toString(), attachments: $files->handle($request, $workspace, $user), skillId: $skillId, replacing: $request->filled('replaces_message_id') ? $request->string('replaces_message_id')->toString() : null);

        return ApiResponse::success(['turn_id' => $turn->id, 'status' => $turn->status->value], 'Sent.', 202);
    }
}
