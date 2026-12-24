<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\ExportSkillRequest;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Link a workspace skill to a folder of a two-way repository. */
final class SkillSourceExportController extends Controller
{
    use ManagesSkillSources;

    /** Link it; the next sync writes it to GitHub. */
    public function store(ExportSkillRequest $request, Workspace $workspace, SkillSource $skillSource, #[CurrentUser] User $user, SkillSources $sources): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        $skill = Skill::query()->where('workspace_id', $workspace->id)->visibleTo($user, $workspace)->findOrFail($request->string('skill_id')->toString());

        return $this->onGitHub(function () use ($sources, $skillSource, $skill, $request): JsonResponse {
            $sources->export($skillSource, $skill, $request->string('path')->toString());

            return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Skill linked. It will be exported on the next sync.');
        });
    }
}
