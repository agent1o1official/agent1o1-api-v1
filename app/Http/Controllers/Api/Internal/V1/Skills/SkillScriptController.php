<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\SkillScriptRequest;
use App\Http\Resources\Skills\SkillScriptResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillScript;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, add, change and remove a skill's helper scripts. */
final class SkillScriptController extends Controller
{
    /** List the scripts, for those who manage skills: their source isn't something a viewer needs. */
    public function index(Workspace $workspace, Skill $skill, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        return ApiResponse::success(['scripts' => SkillScriptResource::collection($skill->scripts)]);
    }

    /** Add a script. */
    public function store(SkillScriptRequest $request, Workspace $workspace, Skill $skill, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeChange($workspace, $skill, $user);

        $script = $skill->scripts()->create($request->validated());

        return ApiResponse::created(['script' => SkillScriptResource::make($script)], 'Script created successfully.');
    }

    /** Change a script. */
    public function update(SkillScriptRequest $request, Workspace $workspace, Skill $skill, #[CurrentUser] User $user, SkillScript $script): JsonResponse
    {
        $this->authorizeChange($workspace, $skill, $user);
        abort_if($script->skill_id !== $skill->id, 404);

        $script->update($request->validated());

        return ApiResponse::success(['script' => SkillScriptResource::make($script->refresh())], 'Script updated successfully.');
    }

    /** Remove a script. */
    public function destroy(Workspace $workspace, Skill $skill, #[CurrentUser] User $user, SkillScript $script): Response
    {
        $this->authorizeChange($workspace, $skill, $user);
        abort_if($script->skill_id !== $skill->id, 404);

        $script->delete();

        return ApiResponse::noContent();
    }

    /** Stop unless the member may change the skill and it isn't synced. */
    private function authorizeChange(Workspace $workspace, Skill $skill, User $user): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);
        $skill->ensureEditable();
    }
}
