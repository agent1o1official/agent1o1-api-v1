<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Triggers;

use App\Actions\Triggers\CreateTrigger;
use App\Actions\Triggers\UpdateTrigger;
use App\Enums\Triggers\TriggerEventStatus;
use App\Enums\Triggers\TriggerType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Triggers\IndexTriggersRequest;
use App\Http\Requests\Triggers\StoreTriggerRequest;
use App\Http\Requests\Triggers\UpdateTriggerRequest;
use App\Http\Resources\Triggers\TriggerResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Triggers\Trigger;
use App\Models\Workspaces\Workspace;
use App\Services\Triggers\TriggerTargets;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create, change and delete a workspace's triggers. */
final class TriggerController extends Controller
{
    /** List them, newest first, with each one's last event and its last day of outcomes. */
    public function index(IndexTriggersRequest $request, Workspace $workspace, TriggerTargets $targets): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerView]);

        $since = now()->subDay();

        $triggers = Trigger::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('target_type', $targets->types())
            ->withMax('events as last_event_at', 'created_at')
            ->withCount([
                'events as fired_24h_count' => fn (Builder $events): Builder => $events->where('status', TriggerEventStatus::Fired)->where('created_at', '>=', $since),
                'events as failed_24h_count' => fn (Builder $events): Builder => $events->where('status', TriggerEventStatus::Failed)->where('created_at', '>=', $since),
                'events as skipped_24h_count' => fn (Builder $events): Builder => $events->whereIn('status', [TriggerEventStatus::Skipped, TriggerEventStatus::Ignored])->where('created_at', '>=', $since),
                'events as rejected_24h_count' => fn (Builder $events): Builder => $events->where('status', TriggerEventStatus::Rejected)->where('created_at', '>=', $since),
            ])
            ->when($request->string('target_type')->toString(), fn (Builder $query, string $type): Builder => $query->where('target_type', $type))
            ->when($request->string('target_id')->toString(), fn (Builder $query, string $id): Builder => $query->where('target_id', $id))
            ->latest()
            ->orderByDesc('id')
            ->cursorPaginate($request->integer('per_page', 25))
            ->withQueryString();

        return ApiResponse::cursorPaginated(TriggerResource::collection($triggers));
    }

    /** Create one. */
    public function store(StoreTriggerRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateTrigger $createTrigger): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerManage]);

        /** @var array{preset?: ?string, config?: ?array<string, mixed>, is_active?: ?bool, credential_id?: ?string, signing_secret?: ?string} $data */
        $data = $request->safe()->only(['preset', 'config', 'is_active', 'credential_id', 'signing_secret']);

        $trigger = $createTrigger->handle($workspace, $request->string('target_type')->toString(), $request->string('target_id')->toString(), $request->enum('type', TriggerType::class) ?? TriggerType::Manual, $data, $user);

        return ApiResponse::created(['trigger' => TriggerResource::make($trigger)], 'Trigger created successfully.');
    }

    /** Change one. */
    public function update(UpdateTriggerRequest $request, Workspace $workspace, Trigger $trigger, UpdateTrigger $updateTrigger): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerManage]);
        abort_if(! $trigger->isSharedIn($workspace), 404);

        /** @var array{config?: ?array<string, mixed>, is_active?: ?bool, credential_id?: ?string, signing_secret?: ?string} $data */
        $data = $request->safe()->only(['config', 'is_active', 'credential_id', 'signing_secret']);

        return ApiResponse::success(['trigger' => TriggerResource::make($updateTrigger->handle($trigger, $data))], 'Trigger updated successfully.');
    }

    /** Delete one, unless a workflow node owns it, since the next publish would bring it back. */
    public function destroy(Workspace $workspace, Trigger $trigger): JsonResponse|Response
    {
        Gate::authorize('perform', [$workspace, Permission::TriggerManage]);
        abort_if(! $trigger->isSharedIn($workspace), 404);

        if ($trigger->trigger_node_key !== null) {
            return ApiResponse::error('This trigger is part of the workflow. Remove its node from the canvas, then publish.', 422);
        }

        $trigger->delete();

        return ApiResponse::noContent();
    }
}
