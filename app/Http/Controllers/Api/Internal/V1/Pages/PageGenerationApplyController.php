<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\ApplyPageGeneration;
use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageGeneration;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Put an AI design into the page's draft, the old draft saved as a version first. */
final class PageGenerationApplyController extends Controller
{
    /**
     * Apply it.
     *
     * @throws PageChangeRefused
     */
    public function store(Workspace $workspace, Page $page, PageGeneration $generation, #[CurrentUser] User $user, ApplyPageGeneration $apply): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id || $generation->page_id !== $page->id, 404);

        return ApiResponse::success(['page' => PageResource::make($apply->handle($generation->setRelation('page', $page), $user))], 'Applied to the draft.');
    }
}
