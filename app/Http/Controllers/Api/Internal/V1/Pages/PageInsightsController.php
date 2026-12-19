<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageInsights;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** How a page is doing over the last days, overall, by day and per version. */
final class PageInsightsController extends Controller
{
    /** Show it. */
    public function show(Request $request, Workspace $workspace, Page $page, PageInsights $insights): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        $request->validate(['days' => ['sometimes', 'integer', 'between:1,365'], 'include_tests' => ['sometimes', 'boolean']]);

        return ApiResponse::success(['insights' => $insights->summary($page, $request->integer('days', 30), $request->boolean('include_tests'))]);
    }
}
