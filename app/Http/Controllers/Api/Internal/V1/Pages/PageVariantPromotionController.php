<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\PromotePageVariant;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** End a page's A/B test with version B the winner. */
final class PageVariantPromotionController extends Controller
{
    /**
     * Promote version B.
     *
     * @throws PageChangeRefused
     */
    public function store(Workspace $workspace, Page $page, PromotePageVariant $promote): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        return ApiResponse::success(['page' => PageResource::make($promote->handle($page))], 'Version B is now the draft. Publish it to make it live.');
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
