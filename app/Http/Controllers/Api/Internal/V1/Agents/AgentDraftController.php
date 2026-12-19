<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\DraftAgent;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\AgentInstructionsRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Draft an agent from a description; nothing is saved until the member makes it. */
final class AgentDraftController extends Controller
{
    /** Draft it. */
    public function store(AgentInstructionsRequest $request, Workspace $workspace, #[CurrentUser] User $user, DraftAgent $draft): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        $request->validate(['description' => ['required', 'string', 'max:5000']]);

        return ApiResponse::success(['draft' => $draft->handle($workspace, $user, $request->string('description')->toString(), $request->pickedModel())]);
    }
}
