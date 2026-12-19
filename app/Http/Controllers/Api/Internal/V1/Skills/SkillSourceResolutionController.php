<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Requests\Skills\ResolveSkillSourceRequest;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Http\JsonResponse;

/** Settle a two-way sync conflict. */
final class SkillSourceResolutionController extends Controller
{
    use ManagesSkillSources;

    /** Record the choice; the next sync applies it. */
    public function store(ResolveSkillSourceRequest $request, Workspace $workspace, SkillSource $skillSource, SkillSources $sources): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        $sources->resolve($skillSource, $request->string('path')->toString(), $request->string('resolution')->toString(), $request->string('commit_sha')->toString(), $request->files());

        return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)], 'Resolution saved. Sync to apply it.');
    }
}
