<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageEvent;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageInsights;
use App\Services\Pages\PagePresenter;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Open a page inside the app the way members use it: its published content, in the variant they are given, with the view counted.
 *
 * With draft=1 a member who may manage pages previews the unpublished draft
 * instead, which is not counted.
 */
final class PageViewController extends Controller
{
    /** Show it. */
    public function show(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, PageInsights $insights, PagePresenter $presenter): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        $draft = $request->boolean('draft');

        if ($draft) {
            Gate::authorize('perform', [$workspace, Permission::PageManage]);
        }

        $visitor = $insights->visitor($page, $request, $user);
        $variant = $draft ? 'a' : $insights->variantFor($page, $visitor);
        $content = $page->contentFor($variant, published: ! $draft);

        abort_if($content === null, 404, 'This page has not been published yet.');
        abort_if(! $draft && ! $page->is_enabled, 404, 'This page is turned off.');

        if (! $draft) {
            $insights->record($page, PageEvent::VIEW, $variant, $visitor);
        }

        return ApiResponse::success(['view' => $presenter->present($page, $content)]);
    }
}
