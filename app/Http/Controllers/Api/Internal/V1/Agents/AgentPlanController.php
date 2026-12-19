<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\RunAgentPlan;
use App\Actions\Agents\SkipPlanStep;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentPlanResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentPlan;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** List the plans of one of the member's agent conversations, skip a step, or run what is left. */
final class AgentPlanController extends Controller
{
    /** List them, newest first. */
    public function index(Workspace $workspace, Agent $agent, AgentConversation $conversation, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeConversation($workspace, $agent, $conversation, $user);

        return ApiResponse::success(['plans' => AgentPlanResource::collection(AgentPlan::query()->where('conversation_id', $conversation->id)->latest()->latest('id')->get())]);
    }

    /** Skip one step, or run the rest of the plan now. */
    public function update(Request $request, Workspace $workspace, Agent $agent, AgentConversation $conversation, AgentPlan $plan, #[CurrentUser] User $user, SkipPlanStep $skip, RunAgentPlan $run): JsonResponse
    {
        $this->authorizeConversation($workspace, $agent, $conversation, $user);
        abort_if($plan->conversation_id !== $conversation->id, 404);
        $request->validate([
            'skip_step' => ['required_without:run', 'prohibits:run', 'integer', 'min:0'],
            'run' => ['sometimes', 'accepted'],
        ]);

        if ($request->filled('skip_step')) {
            return ApiResponse::success(['plan' => AgentPlanResource::make($skip->handle($plan, $request->integer('skip_step')))], 'Step skipped.');
        }

        $turn = $run->handle($plan);

        return ApiResponse::success(['plan' => AgentPlanResource::make($plan->refresh()), 'turn_id' => $turn->id], 'Running the plan.', 202);
    }

    /** Make sure the conversation is the member's own, with an agent in this workspace. */
    private function authorizeConversation(Workspace $workspace, Agent $agent, AgentConversation $conversation, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentChat]);
        abort_if($agent->workspace_id !== $workspace->id || $conversation->agent_id !== $agent->id || $conversation->user_id !== $user->id, 404);
    }
}
