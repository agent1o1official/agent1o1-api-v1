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
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Count what a member does on a live page in the app, as the public link counts it for visitors. */
final class PageEventController extends Controller
{
    /** Count it. */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, PageInsights $insights): Response
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        abort_if(! $page->isPublished(), 404, 'This page has not been published yet.');
        $request->validate(['type' => ['required', Rule::in(PageEvent::REPORTABLE)]]);

        $visitor = $insights->visitor($page, $request, $user);
        $insights->record($page, $request->string('type')->toString(), $insights->variantFor($page, $visitor), $visitor);

        return ApiResponse::noContent();
    }
}
