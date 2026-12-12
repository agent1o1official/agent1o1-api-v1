<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\SkillRepositoryAccessRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillPublishing;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** Check whether an account can publish skills to a repository, and why not. */
final class SkillRepositoryAccessController extends Controller
{
    use ManagesSkillSources;

    /** Check the access. */
    public function store(SkillRepositoryAccessRequest $request, Workspace $workspace, #[CurrentUser] User $user, SkillPublishing $publishing): JsonResponse
    {
        $this->authorizeSource($workspace);

        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return $this->onGitHub(fn (): JsonResponse => ApiResponse::success(['access' => $publishing->access($workspace, $user, $data)]));
    }
}
