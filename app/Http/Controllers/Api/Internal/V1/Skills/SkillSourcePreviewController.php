<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\SkillSourceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

/** List the skills a repository folder holds before connecting it. */
final class SkillSourcePreviewController extends Controller
{
    use ManagesSkillSources;

    /** Read the repository and list its skills. */
    public function store(SkillSourceRequest $request, Workspace $workspace, #[CurrentUser] User $user, SkillSources $sources): JsonResponse
    {
        $this->authorizeSource($workspace);

        return $this->onGitHub(fn (): JsonResponse => ApiResponse::success(['preview' => $sources->preview($workspace, $user, $request->source())]));
    }
}
