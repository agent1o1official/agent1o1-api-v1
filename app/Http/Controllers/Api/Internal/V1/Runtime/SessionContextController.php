<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Context\ContextMeter;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Show how full a chat's memory is. */
final class SessionContextController extends Controller
{
    /** Show it. */
    public function show(Workspace $workspace, Session $session, #[CurrentUser] User $user, SessionHosts $hosts, ContextMeter $meter): JsonResponse
    {
        abort_if($session->workspace_id !== $workspace->id || ! $hosts->for($session)->canAccess($user, $session), 404);

        return ApiResponse::success(['context' => $meter->measure($session)]);
    }
}
