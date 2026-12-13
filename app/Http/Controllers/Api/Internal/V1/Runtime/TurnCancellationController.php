<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Actions\Runtime\CancelTurn;
use App\Http\Controllers\Controller;
use App\Http\Resources\Runtime\TurnResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Turn;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Stop a turn. */
final class TurnCancellationController extends Controller
{
    /** Stop it. */
    public function store(Workspace $workspace, Turn $turn, #[CurrentUser] User $user, SessionHosts $hosts, CancelTurn $cancel): JsonResponse
    {
        abort_if($turn->session->workspace_id !== $workspace->id || ! $hosts->for($turn->session)->canAccess($user, $turn->session), 404);

        return ApiResponse::success(['turn' => TurnResource::make($cancel->handle($turn))], 'Stopping.');
    }
}
