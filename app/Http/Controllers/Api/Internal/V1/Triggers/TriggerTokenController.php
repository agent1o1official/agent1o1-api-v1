<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Actions\Triggers\RotateTriggerToken;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Triggers\TriggerResource;
use App\Http\Responses\ApiResponse;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Give a webhook trigger a new URL. */
final class TriggerTokenController extends Controller
{
    /** Rotate its token; the old URL stops working at once. */
    public function store(Workspace $workspace, Trigger $trigger, RotateTriggerToken $rotate): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerManage]);
        abort_if(! $trigger->isSharedIn($workspace), 404);

        return ApiResponse::success(['trigger' => TriggerResource::make($rotate->handle($trigger))], 'Token rotated successfully.');
    }
}
