<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\DuplicatePage;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Copy a page. */
final class PageDuplicateController extends Controller
{
    /** Copy it. */
    public function store(Workspace $workspace, Page $page, #[CurrentUser] User $user, DuplicatePage $duplicate): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::created(['page' => PageResource::make($duplicate->handle($page, $user))], 'Page copied.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
