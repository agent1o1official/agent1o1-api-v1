<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Triggers\IndexTriggerEventsRequest;
use App\Http\Resources\Triggers\TriggerEventResource;
use App\Http\Responses\ApiResponse;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** List the events a trigger got. */
final class TriggerEventController extends Controller
{
    /** List them, newest first. */
    public function index(IndexTriggerEventsRequest $request, Workspace $workspace, Trigger $trigger): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerView]);
        abort_if($trigger->workspace_id !== $workspace->id, 404);

        $statuses = $request->array('status');

        $events = $trigger->events()
            ->when($statuses !== [], fn (Builder $events): Builder => $events->whereIn('status', $statuses))
            ->latest()
            ->paginate($request->integer('per_page', 25));

        return ApiResponse::paginated(TriggerEventResource::collection($events));
    }
}
