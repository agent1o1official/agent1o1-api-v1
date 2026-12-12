<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\ApplySkillUpstreamRequest;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillForks;
use Illuminate\Http\JsonResponse;

/** Review a fork's original repository updates, and merge the reviewed ones. */
final class SkillSourceUpstreamController extends Controller
{
    use ManagesSkillSources;

    public function __construct(
        private readonly SkillForks $forks,
    ) {}

    /** Show what the original changed. */
    public function index(Workspace $workspace, SkillSource $skillSource): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        return $this->onGitHub(fn (): JsonResponse => ApiResponse::success(['upstream' => $this->forks->upstream($skillSource)]));
    }

    /** Merge the reviewed updates into the fork. */
    public function store(ApplySkillUpstreamRequest $request, Workspace $workspace, SkillSource $skillSource): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        return $this->onGitHub(function () use ($request, $skillSource): JsonResponse {
            $this->forks->applyUpstream($skillSource, $request->string('fork_sha')->toString(), $request->string('upstream_sha')->toString());

            return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Original updates merged. Sync to import them.');
        });
    }
}
