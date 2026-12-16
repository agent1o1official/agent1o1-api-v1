<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Resources\Runtime\SubagentTaskResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Runtime\SubagentTask;
use App\Models\Runtime\ToolCall;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** List the sub-agents a chat has working for it, for its progress cards. */
final class SubagentTaskController extends Controller
{
    private const int LIMIT = 50;

    /** List the latest, oldest first. */
    public function index(Workspace $workspace, Session $session, #[CurrentUser] User $user, SessionHosts $hosts): JsonResponse
    {
        abort_if($session->workspace_id !== $workspace->id || ! $hosts->for($session)->canAccess($user, $session), 404);

        $tasks = SubagentTask::query()
            ->select('runtime_subagent_tasks.*')
            ->addSelect(['current_tool' => ToolCall::query()->select('tool')->whereColumn('session_id', 'runtime_subagent_tasks.session_id')->latest()->latest('id')->limit(1)])
            ->where('parent_session_id', $session->id)
            ->latest()
            ->latest('id')
            ->limit(self::LIMIT)
            ->get();

        return ApiResponse::success(['tasks' => SubagentTaskResource::collection($tasks->reverse()->values())]);
    }
}
