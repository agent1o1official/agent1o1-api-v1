<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\RotatePageLink;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Give a page a new link, breaking the old one. */
final class PageLinkController extends Controller
{
    /** Rotate it. */
    public function store(Workspace $workspace, Page $page, RotatePageLink $rotate): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($rotate->handle($page))], 'The old link no longer works.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
