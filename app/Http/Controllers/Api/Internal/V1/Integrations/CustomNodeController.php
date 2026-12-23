<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Integrations;

use App\Actions\Integrations\DeleteCustomNode;
use App\Actions\Integrations\SaveCustomNode;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Integrations\SaveCustomNodeRequest;
use App\Http\Resources\Integrations\CustomNodeResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Integrations\CustomNode;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Manage a workspace's custom nodes. */
final class CustomNodeController extends Controller
{
    /** List the active ones. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeView]);

        return ApiResponse::success(['nodes' => CustomNodeResource::collection(
            CustomNode::query()->whereBelongsTo($workspace)->with('category')->where('is_active', true)->orderBy('name')->get(),
        )]);
    }

    /** Show one. */
    public function show(Workspace $workspace, CustomNode $node): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeView]);
        abort_unless($node->workspace_id === $workspace->id, 404);

        return ApiResponse::success(['node' => CustomNodeResource::make($node->load('category'))]);
    }

    /** Add one. */
    public function store(SaveCustomNodeRequest $request, Workspace $workspace, #[CurrentUser] User $user, SaveCustomNode $saveCustomNode): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeManage]);

        return ApiResponse::created(['node' => CustomNodeResource::make($saveCustomNode->handle($workspace, $user, $request->fields())->load('category'))], 'Node created.');
    }

    /** Change one. */
    public function update(SaveCustomNodeRequest $request, Workspace $workspace, CustomNode $node, #[CurrentUser] User $user, SaveCustomNode $saveCustomNode): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::NodeManage]);
        abort_unless($node->workspace_id === $workspace->id, 404);

        return ApiResponse::success(['node' => CustomNodeResource::make($saveCustomNode->handle($workspace, $user, $request->fields(), $node)->load('category'))], 'Node updated.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, CustomNode $node, DeleteCustomNode $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::NodeManage]);
        abort_unless($node->workspace_id === $workspace->id, 404);

        $delete->handle($node);

        return ApiResponse::noContent();
    }
}
