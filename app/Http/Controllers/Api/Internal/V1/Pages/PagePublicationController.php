<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\PublishPage;
use App\Actions\Pages\UnpublishPage;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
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
    public function store(Workspace $workspace, Page $page, #[CurrentUser] User $user, PublishPage $publish): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($publish->handle($page->load('workflow'), $user))], 'Published.');
    }

    /** Take it offline. */
    public function destroy(Workspace $workspace, Page $page, UnpublishPage $unpublish): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($unpublish->handle($page))], 'Unpublished.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
