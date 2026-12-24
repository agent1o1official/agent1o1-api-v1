<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Ai\ChooseModelSource;
use App\Actions\Ai\ResetModelSource;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateModelPreferenceRequest;
use App\Http\Resources\Ai\ModelSourceChoiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Choose where a workspace's calls to one model run. */
final class WorkspaceModelPreferenceController extends Controller
{
    /** Pick a source; it must be offered and available right now, and Automatic clears the choice. */
    public function update(UpdateModelPreferenceRequest $request, Workspace $workspace, string $modelCatalogId, #[CurrentUser] User $user, ChooseModelSource $choose): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        $choice = $choose->handle($workspace, $user, $modelCatalogId, $request->string('source')->toString(), $request->boolean('strict'));

        return ApiResponse::success(['preference' => ModelSourceChoiceResource::make($choice)], 'Model source updated.');
    }

    /** Go back to Automatic. */
    public function destroy(Workspace $workspace, string $modelCatalogId, ResetModelSource $reset): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        return ApiResponse::success(['preference' => ModelSourceChoiceResource::make($reset->handle($workspace, $modelCatalogId))], 'Model source reset to Automatic.');
    }
}
