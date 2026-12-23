<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\CreateTemplateCollection;
use App\Actions\Templates\DeleteTemplateCollection;
use App\Actions\Templates\UpdateTemplateCollection;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\TemplateDetailsRequest;
use App\Http\Resources\Templates\TemplateCollectionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Templates\TemplateCollection;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Template collections: the workspace's own and the platform's, and making, changing and deleting the workspace's own. */
final class TemplateCollectionController extends Controller
{
    /** List them, with their templates. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);

        return ApiResponse::success(['collections' => TemplateCollectionResource::collection(TemplateCollection::query()->visibleTo($workspace)->with('items.template')->orderBy('name')->get())]);
    }

    /** Make one. */
    public function store(TemplateDetailsRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateTemplateCollection $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        $details = $request->details();
        abort_if(blank($details['name'] ?? null), 422, 'Give the collection a name.');
        $collection = $create->handle($workspace, $user, (string) $details['name'], $details);

        return ApiResponse::created(['collection' => TemplateCollectionResource::make($collection->load('items.template'))], 'Collection created.');
    }

    /** Read one. */
    public function show(Workspace $workspace, TemplateCollection $collection): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        abort_unless($collection->isVisibleTo($workspace), 404);

        return ApiResponse::success(['collection' => TemplateCollectionResource::make($collection->load('items.template'))]);
    }

    /** Change one of the workspace's own. */
    public function update(TemplateDetailsRequest $request, Workspace $workspace, TemplateCollection $collection, UpdateTemplateCollection $update): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($collection->workspace_id !== $workspace->id, 404);

        $update->handle($collection, $request->details());

        return ApiResponse::success(['collection' => TemplateCollectionResource::make($collection->load('items.template'))], 'Saved.');
    }

    /** Delete one of the workspace's own; its templates stay. */
    public function destroy(Workspace $workspace, TemplateCollection $collection, DeleteTemplateCollection $delete): Response
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($collection->workspace_id !== $workspace->id, 404);

        $delete->handle($collection);

        return ApiResponse::noContent();
    }
}
