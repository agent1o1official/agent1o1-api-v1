<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Actions\Skills\CompleteSkillFork;
use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Switch a repository to its fork once GitHub has the fork ready. */
final class SkillSourceForkCompletionController extends Controller
{
    use ManagesSkillSources;

    /** Try the switch; a failure is kept on the source. */
    public function store(Workspace $workspace, SkillSource $skillSource, CompleteSkillFork $complete): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        try {
            $complete->handle($skillSource);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)]);
    }
}
