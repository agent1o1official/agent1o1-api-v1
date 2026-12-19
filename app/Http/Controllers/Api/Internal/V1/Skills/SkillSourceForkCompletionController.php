<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Skills;

use App\Enums\Skills\SkillSourceStatus;
use App\Http\Controllers\Api\Internal\V1\Skills\Concerns\ManagesSkillSources;
use App\Http\Controllers\Controller;
use App\Http\Resources\Skills\SkillSourceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Skills\SkillSource;
use App\Models\Workspaces\Workspace;
use App\Services\Skills\Sources\SkillForks;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Switch a repository to its fork once GitHub has the fork ready. */
final class SkillSourceForkCompletionController extends Controller
{
    use ManagesSkillSources;

    /** Try the switch; a failure is kept on the source. */
    public function store(Workspace $workspace, SkillSource $skillSource, SkillForks $forks): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        try {
            $forks->complete($skillSource);
        } catch (RuntimeException $e) {
            $skillSource->forceFill(['status' => SkillSourceStatus::Failed, 'last_error' => $e->getMessage()])->save();

            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success(['source' => SkillSourceResource::make($skillSource)]);
    }
}
