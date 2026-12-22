<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\SavePageVersion;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageVersionResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** A page's saved versions: list them, save the draft as one, and read one by its number. */
final class PageVersionController extends Controller
{
    /** List them, newest first, for those who build pages: like drafts, the history is theirs. */
    public function index(Workspace $workspace, Page $page): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['versions' => PageVersionResource::collection($page->versions()->with('creator')->latest('number')->get())]);
    }

    /** Save the draft as a version, with an optional label. */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, SavePageVersion $save): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        $request->validate(['label' => ['nullable', 'string', 'max:120']]);

        $version = $save->handle($page, $user, $request->filled('label') ? $request->string('label')->toString() : null);

        return ApiResponse::created(['version' => PageVersionResource::make($version)], 'Version saved.');
    }

    /** Read one. */
    public function show(Workspace $workspace, Page $page, int $version): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        return ApiResponse::success(['version' => PageVersionResource::make($page->versions()->where('number', $version)->firstOrFail())]);
    }
}
