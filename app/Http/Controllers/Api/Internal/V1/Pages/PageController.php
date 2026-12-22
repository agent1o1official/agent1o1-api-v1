<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\CreatePage;
use App\Actions\Pages\DeletePage;
use App\Actions\Pages\UpdatePage;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Billing\FeatureNotAvailable;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pages\StorePageRequest;
use App\Http\Requests\Pages\UpdatePageRequest;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** A workspace's pages: list them, make one for a Playbook, read, change and delete one. */
final class PageController extends Controller
{
    private const int PER_PAGE = 50;

    /** List them, newest change first, by Playbook or a search, each with how often it was used, not counting tests. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        $request->validate(['workflow_id' => ['nullable', 'uuid']]);

        $search = $request->string('search')->trim()->toString();
        $pages = Page::query()
            ->where('workspace_id', $workspace->id)
            ->when($request->filled('workflow_id'), fn (Builder $query): Builder => $query->where('workflow_id', $request->string('workflow_id')->toString()))
            ->when($search !== '', fn (Builder $query): Builder => $query->whereLike('name', '%'.addcslashes($search, '\\%_').'%'))
            ->with('workflow.currentVersion')
            ->withCount(['submissions as runs_count' => fn (Builder $query): Builder => $query->where('is_test', false)])
            ->withMax(['submissions as last_run_at' => fn (Builder $query): Builder => $query->where('is_test', false)], 'created_at')
            ->withCasts(['last_run_at' => 'datetime'])
            ->latest('updated_at')
            ->latest('id')
            ->cursorPaginate(self::PER_PAGE);

        return ApiResponse::cursorPaginated(PageResource::collection($pages));
    }

    /** Make one for a Playbook, starting from a layout of its inputs and outputs. */
    public function store(StorePageRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreatePage $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);

        $workflow = Workflow::query()->where('workspace_id', $workspace->id)->findOrFail($request->string('workflow_id')->toString());
        $page = $create->handle($workflow, $user, $request->filled('name') ? $request->string('name')->toString() : null, $request->filled('description') ? $request->string('description')->toString() : null);

        return ApiResponse::created(['page' => PageResource::make($page->setRelation('workflow', $workflow))], 'Page created.');
    }

    /** Read one, with what stops it publishing. */
    public function show(Workspace $workspace, Page $page): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['page' => PageResource::make($page->load('workflow'))]);
    }

    /**
     * Change one.
     *
     * @throws PageChangeRefused
     * @throws FeatureNotAvailable
     */
    public function update(UpdatePageRequest $request, Workspace $workspace, Page $page, UpdatePage $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();

        return ApiResponse::success(['page' => PageResource::make($update->handle($page, $changes)->load('workflow'))], 'Saved.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, Page $page, DeletePage $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        $delete->handle($page);

        return ApiResponse::noContent();
    }
}
