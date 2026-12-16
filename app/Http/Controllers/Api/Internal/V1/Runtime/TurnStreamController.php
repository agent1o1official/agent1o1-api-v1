<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Requests\Runs\LiveEventsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runs\LiveEvents;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Catch up on a reply being written, by Orb or an agent, after the last live event the app saw. */
final class TurnStreamController extends Controller
{
    /** Get the events after the given number; once done, or when truncated, the app reads the session's messages instead. */
    public function __invoke(LiveEventsRequest $request, Workspace $workspace, Turn $turn, #[CurrentUser] User $user, SessionHosts $hosts, LiveEvents $live): JsonResponse
    {
        abort_if($turn->session->workspace_id !== $workspace->id || ! $hosts->for($turn->session)->canAccess($user, $turn->session), 404);

        return ApiResponse::success([...$live->since($turn->id, $request->afterSeq()), 'done' => $turn->status->isFinished(), 'status' => $turn->status->value]);
    }
}
