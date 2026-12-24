<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Actions\Skills\CreateSkill;
use App\Actions\Skills\DeleteSkill;
use App\Actions\Skills\UpdateSkill;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\StoreSkillRequest;
use App\Http\Requests\Skills\UpdateSkillRequest;
use App\Http\Resources\Skills\SkillResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create, show, change and remove a workspace's skills. */
final class SkillController extends Controller
{
    /** List the skills, newest first. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $skills = Skill::query()
            ->with('source')
            ->where('workspace_id', $workspace->id)
            ->visibleTo($user, $workspace)
            ->latest()
            ->orderByDesc('id')
            ->cursorPaginate(min(max($request->integer('per_page', 20), 1), 100))
            ->withQueryString();

        return ApiResponse::cursorPaginated(SkillResource::collection($skills));
    }

    /** Create a skill. */
    public function store(StoreSkillRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateSkill $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return ApiResponse::created(['skill' => SkillResource::make($create->handle($workspace, $user, $data))], 'Skill created successfully.');
    }

    /** Show a skill. */
    public function show(Workspace $workspace, Skill $skill, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        return ApiResponse::success(['skill' => SkillResource::make($skill)]);
    }

    /** Change a skill. */
    public function update(UpdateSkillRequest $request, Workspace $workspace, Skill $skill, #[CurrentUser] User $user, UpdateSkill $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return ApiResponse::success(['skill' => SkillResource::make($update->handle($skill, $data)->refresh())], 'Skill updated successfully.');
    }

    /** Remove a skill; a synced one goes from its repository. */
    public function destroy(Workspace $workspace, Skill $skill, #[CurrentUser] User $user, DeleteSkill $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        $delete->handle($skill);

        return ApiResponse::noContent();
    }
}
