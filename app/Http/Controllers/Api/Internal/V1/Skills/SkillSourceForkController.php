<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\ForkSkillSourceRequest;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillForks;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Start moving a repository onto the member's fork, or cancel that and keep the original. */
final class SkillSourceForkController extends Controller
{
    use ManagesSkillSources;

    public function __construct(
        private readonly SkillForks $forks,
    ) {}

    /** Create the fork, or use an existing one. */
    public function store(ForkSkillSourceRequest $request, Workspace $workspace, SkillSource $skillSource, #[CurrentUser] User $user): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        return $this->onGitHub(function () use ($request, $skillSource, $user): JsonResponse {
            $this->forks->begin($skillSource, $user, $request->string('credential_id')->toString(), $request->filled('fork_repo') ? $request->string('fork_repo')->toString() : null);

            return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Preparing your fork.');
        });
    }

    /** Keep the original repository. */
    public function destroy(Workspace $workspace, SkillSource $skillSource): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        $this->forks->cancel($skillSource);

        return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Original repository connection kept.');
    }
}
