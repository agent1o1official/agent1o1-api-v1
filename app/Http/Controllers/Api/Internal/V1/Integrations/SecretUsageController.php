<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Contracts\Integrations\ReportsStepUse;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Integrations\StepUseResource;
use App\Http\Responses\ApiResponse;
use App\Models\Integrations\Secret;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Show what would break if a secret or variable went away. */
final class SecretUsageController extends Controller
{
    /** List the workflows with steps that reference it. */
    public function index(Workspace $workspace, Secret $secret, ReportsStepUse $steps): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::SecretView]);
        abort_unless($secret->workspace_id === $workspace->id, 404);

        return ApiResponse::success(['usage' => ['workflows' => StepUseResource::collection($steps->ofSecret($secret))]]);
    }
}
