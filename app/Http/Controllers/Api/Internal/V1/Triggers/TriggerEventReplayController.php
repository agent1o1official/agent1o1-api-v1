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
use App\Models\Triggers\TriggerEvent;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerIntake;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Run a past event's payload again. */
final class TriggerEventReplayController extends Controller
{
    /** Queue it as a new event. */
    public function store(Workspace $workspace, Trigger $trigger, TriggerEvent $event, TriggerTargets $targets, TriggerIntake $intake): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::RunTrigger]);
        abort_if($trigger->workspace_id !== $workspace->id || $event->trigger_id !== $trigger->id, 404);

        if ($event->payload === null) {
            return ApiResponse::error("This event's payload was cleared, so it cannot be replayed.", 422);
        }

        if (! $trigger->is_active || ! $targets->canRun($trigger)) {
            return ApiResponse::error("This trigger's target cannot be run right now.", 409);
        }

        $replayed = $intake->receive($trigger, new IncomingEvent(TriggerType::Manual, $event->payload));

        return ApiResponse::success(['event' => TriggerEventResource::make($replayed)], 'Replay queued.', 202);
    }
}
