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
use App\Services\Skills\Sources\SkillSources;
use Illuminate\Http\JsonResponse;

/** Sync a skill repository now. */
final class SkillSourceSyncController extends Controller
{
    use ManagesSkillSources;

    /** Queue the sync; a publish-once source may be gone when it finishes. */
    public function store(Workspace $workspace, SkillSource $skillSource, SkillSources $sources): JsonResponse
    {
        $this->authorizeSource($workspace, $skillSource);

        $sources->queueSync($skillSource, force: true);
        $fresh = $skillSource->fresh() ?? $skillSource->forceFill(['status' => SkillSourceStatus::Ready]);

        return ApiResponse::success(['source' => SkillSourceResource::make($fresh->load('credential:id,name'))], 'Syncing.');
    }
}
