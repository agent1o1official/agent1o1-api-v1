<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\SkillReferenceRequest;
use App\Http\Resources\Skills\SkillReferenceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillReference;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, add, change and remove a skill's reference material; each change bumps the skill's version. */
final class SkillReferenceController extends Controller
{
    /** List the references in order. */
    public function index(Workspace $workspace, Skill $skill): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($skill->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['references' => SkillReferenceResource::collection($skill->references)]);
    }

    /** Add a reference. */
    public function store(SkillReferenceRequest $request, Workspace $workspace, Skill $skill): JsonResponse
    {
        $this->authorizeChange($workspace, $skill);

        $reference = $skill->references()->create($request->validated());
        $skill->bumpVersion();

        return ApiResponse::created(['reference' => SkillReferenceResource::make($reference)], 'Reference created successfully.');
    }

    /** Change a reference. */
    public function update(SkillReferenceRequest $request, Workspace $workspace, Skill $skill, SkillReference $reference): JsonResponse
    {
        $this->authorizeChange($workspace, $skill);
        abort_if($reference->skill_id !== $skill->id, 404);

        $reference->update($request->validated());

        if ($reference->wasChanged(['title', 'content', 'sort_order'])) {
            $skill->bumpVersion();
        }

        return ApiResponse::success(['reference' => SkillReferenceResource::make($reference->refresh())], 'Reference updated successfully.');
    }

    /** Remove a reference. */
    public function destroy(Workspace $workspace, Skill $skill, SkillReference $reference): Response
    {
        $this->authorizeChange($workspace, $skill);
        abort_if($reference->skill_id !== $skill->id, 404);

        $reference->delete();
        $skill->bumpVersion();

        return ApiResponse::noContent();
    }

    /** Stop unless the member may change the skill and it isn't synced. */
    private function authorizeChange(Workspace $workspace, Skill $skill): void
    {
        Gate::authorize('perform', [$workspace, Permission::AgentSkillManage]);
        abort_if($skill->workspace_id !== $workspace->id, 404);
        $skill->ensureEditable();
    }
}
