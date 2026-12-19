<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Ai\ModelCatalogResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModelView;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Show the models people can pick, as a member of a workspace sees them when one is named. */
final class ModelCatalogController extends Controller
{
    /** List the active, public models in catalogue order. */
    public function index(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $workspaceId = $request->string('workspace_id')->toString();
        $workspace = Str::isUuid($workspaceId) ? Workspace::query()->find($workspaceId) : null;
        $role = $workspace?->roleOf($user);
        $view = $workspace !== null && $role !== null
            ? WorkspaceModelView::forMember($workspace->id, $user->id, canChooseSource: $role->has(Permission::WorkspaceUpdate))
            : WorkspaceModelView::platform();

        $catalog = ModelCatalog::query()
            ->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true), 'minPlan'])
            ->where('is_active', true)
            ->where('is_internal', false)
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get();

        return ApiResponse::success(['model_catalog' => $catalog->map(fn (ModelCatalog $entry): ModelCatalogResource => ModelCatalogResource::make($entry)->withView($view))]);
    }
}
