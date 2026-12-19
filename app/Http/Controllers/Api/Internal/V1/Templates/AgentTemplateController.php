<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\SaveAsTemplate;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\TemplateDetailsRequest;
use App\Http\Resources\Templates\TemplateResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Save an agent as one of the workspace's templates. */
final class AgentTemplateController extends Controller
{
    /** Save it, without any connected account. */
    public function store(TemplateDetailsRequest $request, Workspace $workspace, Agent $agent, #[CurrentUser] User $user, SaveAsTemplate $save): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::created(['template' => TemplateResource::make($save->handle($agent, $user, $request->details()))], 'Saved as a template.');
    }
}
