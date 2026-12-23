<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Workflows;

use App\Actions\Workflows\CreateFolder;
use App\Actions\Workflows\DeleteFolder;
use App\Actions\Workflows\UpdateFolder;
use App\Enums\Workflows\FolderType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workflows\StoreFolderRequest;
use App\Http\Requests\Workflows\UpdateFolderRequest;
use App\Http\Resources\Workflows\FolderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Workflows\Folder;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** List, create, change and delete a workspace's folders of workflows or agents. */
final class FolderController extends Controller
{
    /** List the top-level folders of a kind, with their sub-folders. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        $type = $request->enum('type', FolderType::class) ?? FolderType::Workflow;
        Gate::authorize('perform', [$workspace, $type === FolderType::Agent ? Permission::AgentView : Permission::WorkflowView]);

        $folders = Folder::query()->where('workspace_id', $workspace->id)->where('type', $type)->whereNull('parent_id')
            ->with('children')->withCount('workflows')
            ->orderBy('position')->orderBy('id')
            ->cursorPaginate(min(100, max(1, $request->integer('per_page', 50))))->withQueryString();

        return ApiResponse::cursorPaginated(FolderResource::collection($folders));
    }

    /** Create one. */
    public function store(StoreFolderRequest $request, Workspace $workspace, CreateFolder $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, $this->managePermission($request->enum('type', FolderType::class) ?? FolderType::Workflow)]);

        /** @var array{name: string, type: string, color?: ?string, parent_id?: ?string, position?: ?int} $details */
        $details = $request->validated();
        $folder = $create->handle($workspace, $details);

        return ApiResponse::created(['folder' => FolderResource::make($folder)], 'Folder created successfully.');
    }

    /** Change one. */
    public function update(UpdateFolderRequest $request, Workspace $workspace, Folder $folder, UpdateFolder $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, $this->managePermission($folder->type)]);
        abort_if($folder->workspace_id !== $workspace->id, 404);

        /** @var array{name?: string, color?: ?string, parent_id?: ?string, position?: int} $changes */
        $changes = $request->validated();

        return ApiResponse::success(['folder' => FolderResource::make($update->handle($folder, $changes))], 'Folder updated successfully.');
    }

    /** Delete one; what was in it falls back to no folder. */
    public function destroy(Workspace $workspace, Folder $folder, DeleteFolder $delete): Response
    {
        Gate::authorize('perform', [$workspace, $this->managePermission($folder->type)]);
        abort_if($folder->workspace_id !== $workspace->id, 404);

        $delete->handle($folder);

        return ApiResponse::noContent();
    }

    /** Get the permission that manages a kind of folder. */
    private function managePermission(FolderType $type): Permission
    {
        return $type === FolderType::Agent ? Permission::AgentManage : Permission::WorkflowManage;
    }
}
