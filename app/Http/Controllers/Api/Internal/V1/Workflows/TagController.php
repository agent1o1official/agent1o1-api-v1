<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\CreateTag;
use App\Actions\Workflows\DeleteTag;
use App\Actions\Workflows\UpdateTag;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\TagRequest;
use App\Http\Resources\Workflows\TagResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Tag;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create, change and delete a workspace's tags. */
final class TagController extends Controller
{
    /** List them by name, with how many workflows each labels. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowView]);

        return ApiResponse::success(['tags' => TagResource::collection(Tag::query()->where('workspace_id', $workspace->id)->withCount('workflows')->orderBy('name')->get())]);
    }

    /** Create one. */
    public function store(TagRequest $request, Workspace $workspace, CreateTag $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        /** @var array{name: string, color?: ?string} $details */
        $details = $request->validated();

        return ApiResponse::created(['tag' => TagResource::make($create->handle($workspace, $details))], 'Tag created successfully.');
    }

    /** Change one. */
    public function update(TagRequest $request, Workspace $workspace, Tag $tag, UpdateTag $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($tag->workspace_id !== $workspace->id, 404);

        /** @var array{name?: string, color?: ?string} $changes */
        $changes = $request->validated();

        return ApiResponse::success(['tag' => TagResource::make($update->handle($tag, $changes))], 'Tag updated successfully.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, Tag $tag, DeleteTag $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($tag->workspace_id !== $workspace->id, 404);

        $delete->handle($tag);

        return ApiResponse::noContent();
    }
}
