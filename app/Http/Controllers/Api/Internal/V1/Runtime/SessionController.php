<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Runtime;

use App\Http\Controllers\Controller;
use App\Http\Resources\Runtime\SessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runtime\Session;
use App\Models\Workspaces\Workspace;
use App\Services\Runtime\Hosts\SessionHosts;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;

/** Show a runtime session with its messages and recent turns, as its host allows. */
final class SessionController extends Controller
{
    /** Show it. */
    public function show(Workspace $workspace, Session $session, #[CurrentUser] User $user, SessionHosts $hosts): JsonResponse
    {
        abort_if($session->workspace_id !== $workspace->id || ! $hosts->for($session)->canAccess($user, $session), 404);

        return ApiResponse::success(['session' => SessionResource::make($session->load([
            'messages' => fn (HasMany $query): HasMany => $query->oldest()->oldest('id')->limit(200),
            'turns' => fn (HasMany $query): HasMany => $query->latest()->latest('id')->limit(20),
        ]))]);
    }
}
