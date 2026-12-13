<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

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
use Illuminate\Support\Str;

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
    public function store(TemplateDetailsRequest $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        $details = $request->details();
        abort_if(blank($details['name'] ?? null), 422, 'Give the collection a name.');
        $name = (string) $details['name'];
        $slug = Str::slug($name) ?: 'collection';

        for ($base = $slug, $number = 2; TemplateCollection::query()->where('workspace_id', $workspace->id)->where('slug', $slug)->exists(); $number++) {
            $slug = "{$base}-{$number}";
        }

        $collection = TemplateCollection::query()->create([...$details, 'workspace_id' => $workspace->id, 'name' => $name, 'slug' => $slug, 'created_by' => $user->id]);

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
    public function update(TemplateDetailsRequest $request, Workspace $workspace, TemplateCollection $collection): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($collection->workspace_id !== $workspace->id, 404);

        $collection->update(array_filter($request->details(), fn (mixed $value, string $key): bool => $key !== 'name' || filled($value), ARRAY_FILTER_USE_BOTH));

        return ApiResponse::success(['collection' => TemplateCollectionResource::make($collection->load('items.template'))], 'Saved.');
    }

    /** Delete one of the workspace's own; its templates stay. */
    public function destroy(Workspace $workspace, TemplateCollection $collection): Response
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($collection->workspace_id !== $workspace->id, 404);

        $collection->delete();

        return ApiResponse::noContent();
    }
}
