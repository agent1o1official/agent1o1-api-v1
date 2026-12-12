<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Data\Triggers\IncomingEvent;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Triggers\TriggerEventResource;
use App\Http\Responses\ApiResponse;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerIntake;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run a trigger's target now, by hand. */
final class TriggerRunController extends Controller
{
    /** Queue a run, answering busy when one is already going. */
    public function store(Workspace $workspace, Trigger $trigger, TriggerTargets $targets, TriggerIntake $intake): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($trigger->workspace_id !== $workspace->id, 404);

        if ($targets->isAlreadyRunning($trigger)) {
            return ApiResponse::error('This trigger already has a run in flight.', 409);
        }

        if (! $trigger->is_active || ! $targets->canRun($trigger)) {
            return ApiResponse::error("This trigger's target cannot be run right now.", 409);
        }

        $event = $intake->receive($trigger, new IncomingEvent(TriggerType::Manual));

        return ApiResponse::success(['event' => TriggerEventResource::make($event)], 'Run queued.', 202);
    }
}
