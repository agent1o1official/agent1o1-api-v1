<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\Builder\CreateBuilderSession;
use App\Actions\Workflows\Builder\SendBuilderMessage;
use App\Enums\Workflows\BuilderMessageMode;
use App\Enums\Workflows\BuilderSessionStatus;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\StoreBuilderSessionRequest;
use App\Http\Requests\Workflows\UpdateBuilderSessionRequest;
use App\Http\Resources\Workflows\BuilderMessageResource;
use App\Http\Resources\Workflows\BuilderSessionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowBuilderMessage;
use App\Models\Workflows\WorkflowBuilderSession;
use App\Models\Workspaces\Workspace;
use App\Services\Workflows\Builder\BuilderModels;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** List, start, show, rename, archive and delete builder sessions. */
final class BuilderSessionController extends Controller
{
    /** List the workspace's sessions, archived ones only when asked for, newest activity first. */
    public function index(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        $request->validate(['status' => ['nullable', Rule::enum(BuilderSessionStatus::class)], 'mine' => ['nullable', 'boolean']]);

        $sessions = WorkflowBuilderSession::query()
            ->select(BuilderSessionResource::LIST_COLUMNS)
            ->whereBelongsTo($workspace)
            ->when($request->boolean('mine'), fn (Builder $query): Builder => $query->whereBelongsTo($user))
            ->when(
                $request->filled('status'),
                fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()),
                fn (Builder $query): Builder => $query->whereNot('status', BuilderSessionStatus::Archived),
            )
            ->withCount('messages')
            ->latest('last_activity_at')
            ->latest()
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 25))))
            ->withQueryString();

        return ApiResponse::cursorPaginated(BuilderSessionResource::collection($sessions));
    }

    /** Start a session, sending its first message when one is given. */
    public function store(StoreBuilderSessionRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateBuilderSession $create, SendBuilderMessage $send, BuilderModels $models): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);

        $prompt = $request->filled('prompt') ? $request->string('prompt')->toString() : null;

        if ($prompt !== null) {
            $models->assertAvailableFor($workspace->id, $user->id);
        }

        $workflow = $request->filled('workflow_id') ? Workflow::query()->findOrFail($request->string('workflow_id')->toString()) : null;
        $session = $create->handle($workspace, $user, $request->filled('title') ? $request->string('title')->toString() : null, $workflow);
        $reply = $prompt === null ? null : $send->handle($session, $user, $prompt, $request->enum('mode', BuilderMessageMode::class) ?? BuilderMessageMode::Build, modelCatalogId: $request->filled('model_catalog_id') ? $request->string('model_catalog_id')->toString() : null);

        return ApiResponse::created([
            'session' => BuilderSessionResource::make($session->refresh()),
            'message' => $reply instanceof WorkflowBuilderMessage ? BuilderMessageResource::make($reply) : null,
        ], 'Session created successfully.');
    }

    /** Show a session with its draft and messages. */
    public function show(Workspace $workspace, WorkflowBuilderSession $session): JsonResponse
    {
        $this->authorizeSession($workspace, $session);

        return ApiResponse::success(['session' => BuilderSessionResource::make($session->load(['messages' => fn (HasMany $query): HasMany => $query->oldest()->oldest('id')->with('modelCatalog')]))]);
    }

    /** Rename, archive or unarchive it; unarchiving a promoted session keeps it promoted. */
    public function update(UpdateBuilderSessionRequest $request, Workspace $workspace, WorkflowBuilderSession $session): JsonResponse
    {
        $this->authorizeSession($workspace, $session);

        /** @var array{title?: string, status?: string} $attributes */
        $attributes = $request->validated();

        if (($attributes['status'] ?? null) === BuilderSessionStatus::Active->value && $session->workflow_id !== null) {
            $attributes['status'] = BuilderSessionStatus::Promoted->value;
        }

        $session->update($attributes);

        return ApiResponse::success(['session' => BuilderSessionResource::make($session)], 'Session updated.');
    }

    /** Delete it with its messages and history. */
    public function destroy(Workspace $workspace, WorkflowBuilderSession $session): Response
    {
        $this->authorizeSession($workspace, $session);

        $session->delete();

        return ApiResponse::noContent();
    }

    /** Check the member may use the builder and the session is the workspace's. */
    private function authorizeSession(Workspace $workspace, WorkflowBuilderSession $session): void
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowBuilderUse]);
        abort_if($session->workspace_id !== $workspace->id, 404);
    }
}
