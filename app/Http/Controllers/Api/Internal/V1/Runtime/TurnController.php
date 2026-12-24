<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Resources\Runtime\TurnResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show a turn with its tool calls, as a client polls it while it runs. */
final class TurnController extends Controller
{
    /** Show it. */
    public function show(Workspace $workspace, Turn $turn, #[CurrentUser] User $user, SessionHosts $hosts): JsonResponse
    {
        abort_if($turn->session->workspace_id !== $workspace->id || ! $hosts->for($turn->session)->canAccess($user, $turn->session), 404);

        return ApiResponse::success(['turn' => TurnResource::make($turn->load('toolCalls'))]);
    }
}
