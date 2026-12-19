<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Enums\Agents\ScoreGrade;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Agents\AgentScoreResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Agents\AgentConversation;
use App\Models\Agents\AgentScore;
use App\Models\Workspaces\Workspace;
use App\Services\Agents\Evaluations\ConversationScorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** How an agent's conversations went. */
final class AgentScoreController extends Controller
{
    private const int PER_PAGE = 50;

    /** List the scores, newest first, optionally of one grade. */
    public function index(Request $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);
        $request->validate(['grade' => ['sometimes', Rule::enum(ScoreGrade::class)]]);

        $scores = AgentScore::query()->where('agent_id', $agent->id)
            ->when($request->filled('grade'), fn (Builder $query): Builder => $query->where('grade', $request->string('grade')->toString()))
            ->latest('scored_at')->latest('id')->cursorPaginate(self::PER_PAGE);

        return ApiResponse::cursorPaginated(AgentScoreResource::collection($scores));
    }

    /** Score a conversation now, whether or not scoring is on. */
    public function store(Workspace $workspace, Agent $agent, AgentConversation $conversation, ConversationScorer $scorer): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id || $conversation->agent_id !== $agent->id, 404);

        return ApiResponse::success(['score' => AgentScoreResource::make($scorer->score($conversation))], 'Scored.');
    }
}
