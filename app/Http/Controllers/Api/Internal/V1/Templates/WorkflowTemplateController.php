<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\SaveAsTemplate;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\TemplateDetailsRequest;
use App\Http\Resources\Templates\TemplateResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Save a Playbook as one of the workspace's templates. */
final class WorkflowTemplateController extends Controller
{
    /** Save it, without any connected account. */
    public function store(TemplateDetailsRequest $request, Workspace $workspace, Workflow $workflow, #[CurrentUser] User $user, SaveAsTemplate $save): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        return ApiResponse::created(['template' => TemplateResource::make($save->handle($workflow, $user, $request->details()))], 'Saved as a template.');
    }
}
