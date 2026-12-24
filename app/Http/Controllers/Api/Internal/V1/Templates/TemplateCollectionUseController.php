<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\UseCollection;
use App\Enums\Templates\TemplateType;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Templates\TemplateNotUsable;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Templates\Template;
use App\Models\Templates\TemplateCollection;
use App\Models\Templates\TemplateCollectionItem;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Make everything in a collection at once. */
final class TemplateCollectionUseController extends Controller
{
    /**
     * Use it.
     *
     * @throws TemplateNotUsable
     */
    public function store(Workspace $workspace, TemplateCollection $collection, #[CurrentUser] User $user, UseCollection $use): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        abort_unless($collection->isVisibleTo($workspace), 404);

        foreach (array_unique($collection->items()->with('template')->get()->filter(fn (TemplateCollectionItem $item): bool => $item->getRelation('template') instanceof Template)->map(fn (TemplateCollectionItem $item): TemplateType => $item->template->type)->all(), SORT_REGULAR) as $type) {
            Gate::authorize('perform', [$workspace, $type->createPermission()]);
        }

        return ApiResponse::created($use->handle($collection, $workspace, $user), 'Made from the collection.');
    }
}
