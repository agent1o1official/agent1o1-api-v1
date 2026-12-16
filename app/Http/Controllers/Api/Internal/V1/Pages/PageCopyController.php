<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\CopyPage;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Workflows\Workflow;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Copy a page onto a Playbook in another workspace the member makes pages in. */
final class PageCopyController extends Controller
{
    /** Copy it. */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, CopyPage $copy): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);
        $request->validate([
            'target_workspace_id' => ['required', 'uuid'],
            'workflow_id' => ['required', 'uuid'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $target = Workspace::query()->find($request->string('target_workspace_id')->toString());
        abort_unless($target instanceof Workspace && ! $target->isSuspended() && $target->roleOf($user)?->has(Permission::PageManage) === true, 403, 'You can\'t make pages in that workspace.');

        $workflow = Workflow::query()->where('workspace_id', $target->id)->find($request->string('workflow_id')->toString());
        abort_unless($workflow instanceof Workflow, 404, 'That Playbook isn\'t in that workspace.');

        $copied = $copy->handle($page, $workflow, $user, $request->filled('name') ? $request->string('name')->toString() : null);

        return ApiResponse::created(['page' => PageResource::make($copied)], 'Page copied.');
    }
}
