<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Templates\TemplateCollectionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** The templates in one of the workspace's collections: add one, put them in order, and take one out. */
final class TemplateCollectionItemController extends Controller
{
    /** Add a template the workspace can see, at the end. */
    public function store(Request $request, Workspace $workspace, TemplateCollection $collection): JsonResponse
    {
        $this->authorizeCollection($workspace, $collection);
        $request->validate(['template_id' => ['required', 'uuid']]);

        $template = Template::query()->visibleTo($workspace)->findOrFail($request->string('template_id')->toString());
        abort_if($collection->items()->where('template_id', $template->id)->exists(), 422, 'That template is already in the collection.');
        $collection->items()->create(['template_id' => $template->id, 'position' => Cast::int($collection->items()->max('position')) + 1]);

        return ApiResponse::created(['collection' => TemplateCollectionResource::make($collection->load('items.template'))], 'Added.');
    }

    /** Put the items in the order given. */
    public function update(Request $request, Workspace $workspace, TemplateCollection $collection): JsonResponse
    {
        $this->authorizeCollection($workspace, $collection);
        $request->validate(['item_ids' => ['required', 'array'], 'item_ids.*' => ['uuid']]);

        foreach (Cast::strings($request->input('item_ids')) as $position => $id) {
            $collection->items()->whereKey($id)->update(['position' => $position]);
        }

        return ApiResponse::success(['collection' => TemplateCollectionResource::make($collection->load('items.template'))], 'Reordered.');
    }

    /** Take one out. */
    public function destroy(Workspace $workspace, TemplateCollection $collection, TemplateCollectionItem $item): Response
    {
        $this->authorizeCollection($workspace, $collection);
        abort_if($item->collection_id !== $collection->id, 404);

        $item->delete();

        return ApiResponse::noContent();
    }

    /** Check the member manages templates and the collection is the workspace's own. */
    private function authorizeCollection(Workspace $workspace, TemplateCollection $collection): void
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($collection->workspace_id !== $workspace->id, 404);
    }
}
