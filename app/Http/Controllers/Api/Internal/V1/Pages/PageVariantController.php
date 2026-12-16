<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\CreatePageVariant;
use App\Actions\Pages\RemovePageVariant;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Start or drop a page's version B, for an A/B test. */
final class PageVariantController extends Controller
{
    /**
     * Start version B from the draft.
     *
     * @throws PageChangeRefused
     */
    public function store(Workspace $workspace, Page $page, CreatePageVariant $create): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($create->handle($page))], 'Version B created.');
    }

    /** Drop version B and end the test. */
    public function destroy(Workspace $workspace, Page $page, RemovePageVariant $remove): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($remove->handle($page))], 'Version B removed.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
