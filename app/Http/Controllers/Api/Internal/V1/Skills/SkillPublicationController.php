<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\PublishSkillRequest;
use App\Http\Resources\Skills\SkillResource;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillPublishing;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Publish a workspace skill to a GitHub repository. */
final class SkillPublicationController extends Controller
{
    use ManagesSkillSources;

    /** Link the skill to a new folder and publish it with a sync. */
    public function store(PublishSkillRequest $request, Workspace $workspace, Skill $skill, #[CurrentUser] User $user, SkillPublishing $publishing, SkillSources $sources): JsonResponse
    {
        $this->authorizeSource($workspace);
        abort_if($skill->workspace_id !== $workspace->id || ! $skill->isVisibleTo($user, $workspace), 404);

        return $this->onGitHub(function () use ($publishing, $sources, $workspace, $user, $skill, $request): JsonResponse {
            $source = $publishing->publish($workspace, $user, $skill, $request->destination());
            $sources->queueSync($source, force: true);
            $fresh = $source->fresh();

            return ApiResponse::created(['skill' => SkillResource::make($skill->refresh()), 'source' => $fresh === null ? null : SkillSourceResource::make($fresh)], 'Publishing skill to GitHub.');
        });
    }
}
