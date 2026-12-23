<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\CreateWorkflow;
use App\Actions\Workflows\TrashWorkflow;
use App\Actions\Workflows\UpdateWorkflow;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\IndexWorkflowsRequest;
use App\Http\Requests\Workflows\StoreWorkflowRequest;
use App\Http\Requests\Workflows\UpdateWorkflowRequest;
use App\Http\Resources\Workflows\WorkflowResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Runs\Run;
use App\Models\Workflows\Workflow;
use App\Models\Workflows\WorkflowNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create, show, change and trash a workspace's workflows. */
final class WorkflowController extends Controller
{
    /** List them filtered, sorted and paged on the server, with each one's step types. */
    public function index(IndexWorkflowsRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        $search = trim($request->string('search')->toString());
        $status = $request->string('status')->toString();

        $workflows = Workflow::query()
            ->where('workspace_id', $workspace->id)
            ->visible()
            ->with('tags')
            ->withCount('nodes')
            ->withExists(['favoritedByUsers as is_favorite' => fn (Builder $query): Builder => $query->where('user_id', $user->id)])
            ->addSelect(['last_run_at' => Run::query()->selectRaw('MAX(COALESCE(finished_at, started_at, created_at))')->whereColumn('runs.workflow_id', 'workflows.id')])
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $match): Builder => $match
                ->whereLike('name', '%'.addcslashes($search, '\\%_').'%')
                ->orWhereLike('description', '%'.addcslashes($search, '\\%_').'%')
                ->orWhereHas('tags', fn (Builder $tags): Builder => $tags->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
                ->orWhereHas('nodes', fn (Builder $nodes): Builder => $nodes->whereLike('type', '%'.addcslashes($search, '\\%_').'%'))))
            ->when($status === 'published', fn (Builder $query): Builder => $query->whereNotNull('current_version_id'))
            ->when($status === 'draft', fn (Builder $query): Builder => $query->whereNull('current_version_id'))
            ->when($request->boolean('favorites'), fn (Builder $query): Builder => $query->whereHas('favoritedByUsers', fn (Builder $users): Builder => $users->where('users.id', $user->id)))
            ->when($request->string('tag_id')->toString(), fn (Builder $query, string $tagId): Builder => $query->whereHas('tags', fn (Builder $tags): Builder => $tags->where('tags.id', $tagId)));

        match ($request->string('sort', 'updated')->toString()) {
            'name' => $workflows->orderBy('name'),
            'nodes' => $workflows->orderByDesc('nodes_count'),
            'last_run' => $workflows->orderByRaw('last_run_at desc nulls last'),
            default => $workflows->orderByDesc('updated_at'),
        };

        $page = $workflows->orderBy('id')->paginate($request->integer('per_page', 25))->withQueryString();

        $types = WorkflowNode::query()->whereIn('workflow_id', $page->getCollection()->modelKeys())->select('workflow_id', 'type')->distinct()->get()->groupBy('workflow_id');

        foreach ($page->getCollection() as $workflow) {
            $workflow->setAttribute('node_types', $types->get($workflow->id)?->pluck('type')->values()->all() ?? []);
        }

        return ApiResponse::paginated(WorkflowResource::collection($page));
    }

    /** Create one. */
    public function store(StoreWorkflowRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateWorkflow $createWorkflow): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        /** @var array{name: string, slug?: ?string, description?: ?string, folder_id?: ?string} $data */
        $data = $request->validated();

        return ApiResponse::created(['workflow' => WorkflowResource::make($createWorkflow->handle($workspace, $data, $user))], 'Workflow created successfully.');
    }

    /** Show one with its draft steps. */
    public function show(Workspace $workspace, Workflow $workflow): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['workflow' => WorkflowResource::make($workflow->load(['nodes', 'edges', 'tags']))]);
    }

    /** Change its details. */
    public function update(UpdateWorkflowRequest $request, Workspace $workspace, Workflow $workflow, UpdateWorkflow $updateWorkflow): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        /** @var array{name?: string, slug?: string, description?: ?string, allow_slack_runs?: bool, folder_id?: ?string} $changes */
        $changes = $request->validated();

        return ApiResponse::success(['workflow' => WorkflowResource::make($updateWorkflow->handle($workflow, $changes))], 'Workflow updated successfully.');
    }

    /** Move it to the trash. */
    public function destroy(Workspace $workspace, Workflow $workflow, TrashWorkflow $trash): Response
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($workflow->workspace_id !== $workspace->id, 404);

        $trash->handle($workflow);

        return ApiResponse::noContent();
    }
}
