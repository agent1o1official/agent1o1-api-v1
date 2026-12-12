<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Integrations\ConnectorFailed;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerSampler;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Throwable;

/** Show what a trigger would hand a run right now. */
final class TriggerSampleController extends Controller
{
    /** Read a few items, explaining a failure in words. */
    public function show(Workspace $workspace, Trigger $trigger, TriggerSampler $sampler): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($trigger->workspace_id !== $workspace->id, 404);

        try {
            $items = $sampler->sample($trigger);
        } catch (InvalidArgumentException|ConnectorFailed $e) {
            return ApiResponse::error($e->getMessage(), 422);
        } catch (Throwable $e) {
            report($e);

            return ApiResponse::error('Could not read from the app right now. Try again in a moment.', 422);
        }

        return ApiResponse::success(['items' => $items]);
    }
}
