<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Actions\Pages\AddPageComment;
use App\Actions\Pages\DeletePageComment;
use App\Actions\Pages\UpdatePageComment;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageCommentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageComment;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Comments in a page's builder: anyone who can open the page reads and adds them; a comment is edited by its author, and deleted, or its thread resolved, by its author or someone who manages pages.
 */
final class PageCommentController extends Controller
{
    /** List the threads, oldest first, each with its replies. */
    public function index(Workspace $workspace, Page $page): JsonResponse
    {
        $this->authorizePage($workspace, $page);

        $threads = $page->comments()->whereNull('parent_id')->with(['author', 'resolver', 'replies.author'])->oldest()->get();

        return ApiResponse::success(['comments' => PageCommentResource::collection($threads)]);
    }

    /** Start a thread, about the page or one block, or reply in one. */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, AddPageComment $add): JsonResponse
    {
        $this->authorizePage($workspace, $page);
        $request->validate(['body' => ['required', 'string', 'max:5000'], 'parent_id' => ['nullable', 'uuid'], 'block_id' => ['nullable', 'string', 'max:64']]);

        $parent = $request->filled('parent_id') ? $page->comments()->whereNull('parent_id')->findOrFail($request->string('parent_id')->toString()) : null;
        $comment = $add->handle($page, $user, $request->string('body')->toString(), $parent, $request->filled('block_id') ? $request->string('block_id')->toString() : null);

        return ApiResponse::created(['comment' => PageCommentResource::make($comment->load('author'))]);
    }

    /** Edit a comment's text, or resolve or reopen a thread. */
    public function update(Request $request, Workspace $workspace, Page $page, PageComment $comment, #[CurrentUser] User $user, UpdatePageComment $update): JsonResponse
    {
        $this->authorizePage($workspace, $page);
        abort_if($comment->page_id !== $page->id, 404);
        $request->validate(['body' => ['sometimes', 'string', 'max:5000'], 'resolved' => ['sometimes', 'boolean']]);

        if ($request->has('body')) {
            abort_if($comment->user_id !== $user->id, 403, 'You can only edit your own comments.');
        }

        if ($request->has('resolved')) {
            abort_if($comment->parent_id !== null, 422, 'Resolve the thread, not a reply.');
            $this->authorizeModerating($workspace, $comment, $user);
        }

        $comment = $update->handle($page, $comment, $user, $request->has('body') ? $request->string('body')->toString() : null, $request->has('resolved') ? $request->boolean('resolved') : null);

        return ApiResponse::success(['comment' => PageCommentResource::make($comment->load(['author', 'resolver', 'replies.author']))]);
    }

    /** Delete a comment, or a thread with its replies. */
    public function destroy(Workspace $workspace, Page $page, PageComment $comment, #[CurrentUser] User $user, DeletePageComment $delete): Response
    {
        $this->authorizePage($workspace, $page);
        abort_if($comment->page_id !== $page->id, 404);
        $this->authorizeModerating($workspace, $comment, $user);

        $delete->handle($page, $comment);

        return ApiResponse::noContent();
    }

    /** Check the member can open the page. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }

    /** Let a comment's author, or someone who manages pages, delete it or resolve its thread. */
    private function authorizeModerating(Workspace $workspace, PageComment $comment, User $user): void
    {
        if ($comment->user_id !== $user->id) {
            Gate::authorize('perform', [$workspace, Permission::PageManage]);
        }
    }
}
