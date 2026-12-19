<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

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
    public function store(TagRequest $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);

        $tag = Tag::query()->create([...$request->validated(), 'workspace_id' => $workspace->id]);

        return ApiResponse::created(['tag' => TagResource::make($tag)], 'Tag created successfully.');
    }

    /** Change one. */
    public function update(TagRequest $request, Workspace $workspace, Tag $tag): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($tag->workspace_id !== $workspace->id, 404);

        $tag->update($request->validated());

        return ApiResponse::success(['tag' => TagResource::make($tag)], 'Tag updated successfully.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, Tag $tag): Response
    {
        Gate::authorize('perform', [$workspace, Permission::WorkflowManage]);
        abort_if($tag->workspace_id !== $workspace->id, 404);

        $tag->delete();

        return ApiResponse::noContent();
    }
}
