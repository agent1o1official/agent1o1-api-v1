<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Actions\Skills\DraftSkill;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\DraftSkillRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Draft a skill from a description, for the member to review before saving. */
final class SkillDraftController extends Controller
{
    /** Draft it on the chosen model. */
    public function __invoke(DraftSkillRequest $request, Workspace $workspace, #[CurrentUser] User $user, DraftSkill $draft): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);

        $model = ModelCatalog::query()->findOrFail($request->string('model_catalog_id')->toString());

        return ApiResponse::success(['draft' => $draft->handle($workspace, $user, $model, $request->string('prompt')->toString())]);
    }
}
