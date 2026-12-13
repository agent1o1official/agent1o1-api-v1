<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\Pages;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Put a page live, or take it offline. */
final class PagePublicationController extends Controller
{
    /**
     * Publish the drafts.
     *
     * @throws PageChangeRefused
     */
    public function store(Workspace $workspace, Page $page, #[CurrentUser] User $user, Pages $pages): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($pages->publish($page->load('workflow'), $user))], 'Published.');
    }

    /** Take it offline. */
    public function destroy(Workspace $workspace, Page $page, Pages $pages): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($pages->unpublish($page))], 'Unpublished.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
