<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Agents;

use App\Actions\Agents\CreateAgent;
use App\Actions\Agents\TrashAgent;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agents\AgentRequest;
use App\Http\Resources\Agents\AgentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Agents\Agent;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** A workspace's agents: list them (or the trash), make one, read, change and delete one. */
final class AgentController extends Controller
{
    private const int PER_PAGE = 50;

    /** List them, newest change first, by folder, tag or a search. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);

        $search = $request->string('search')->trim()->toString();

        $agents = Agent::query()
            ->where('workspace_id', $workspace->id)
            ->when($request->boolean('trashed'), fn (Builder $query): Builder => $query->onlyTrashed())
            ->when($request->filled('folder_id'), fn (Builder $query): Builder => $query->where('folder_id', $request->string('folder_id')->toString()))
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->when($request->filled('tag_id'), fn (Builder $query): Builder => $query->whereHas('tags', fn (Builder $tags): Builder => $tags->whereKey($request->string('tag_id')->toString())))
            ->with(['currentVersion', 'tags'])
            ->latest('updated_at')
            ->latest('id')
            ->cursorPaginate(self::PER_PAGE);

        return ApiResponse::cursorPaginated(AgentResource::collection($agents));
    }

    /** Make one. */
    public function store(AgentRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateAgent $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);

        /** @var array<string, mixed> $attributes */
        $attributes = $request->safe()->except('name');
        $agent = $create->handle($workspace, $user, $request->string('name')->toString(), $attributes);

        return ApiResponse::created(['agent' => AgentResource::make($agent->load(['tools', 'currentVersion']))], 'Agent created.');
    }

    /** Read one, with its draft's tools. */
    public function show(Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentView]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['agent' => AgentResource::make($agent->load(['tools', 'tags', 'currentVersion']))]);
    }

    /** Change its draft. */
    public function update(AgentRequest $request, Workspace $workspace, Agent $agent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();

        if (is_array($changes['settings'] ?? null)) {
            $changes['settings'] = [...$agent->settings ?? [], ...$changes['settings']];
        }

        $agent->update($changes);

        return ApiResponse::success(['agent' => AgentResource::make($agent->load(['tools', 'currentVersion']))], 'Saved.');
    }

    /** Move it to the trash, with its triggers switched off. */
    public function destroy(Workspace $workspace, Agent $agent, TrashAgent $trash): Response
    {
        Gate::authorize('perform', [$workspace, Permission::AgentManage]);
        abort_if($agent->workspace_id !== $workspace->id, 404);

        $trash->handle($agent);

        return ApiResponse::noContent();
    }
}
