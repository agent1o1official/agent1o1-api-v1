<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\RestorePageVersion;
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

/** Put a saved version back as a page's draft. */
final class PageVersionRestoreController extends Controller
{
    /** Restore it, saving the current draft first. */
    public function store(Workspace $workspace, Page $page, int $version, #[CurrentUser] User $user, RestorePageVersion $restore): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);

        $restored = $restore->handle($page, $page->versions()->where('number', $version)->firstOrFail(), $user);

        return ApiResponse::success(['page' => PageResource::make($restored)], "Version {$version} is back in the draft.");
    }
}
