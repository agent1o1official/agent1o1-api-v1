<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Workspaces\Permission;
use App\Exceptions\Pages\PageChangeRefused;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pages\PageGenerationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\Page;
use App\Models\Pages\PageGeneration;
use App\Models\Workspaces\Workspace;
use App\Services\Pages\PageGenerations;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Ask AI to design or rework a page; the builder hears page.generation on the page's channel, or reads the generation, when it's done. */
final class PageGenerationController extends Controller
{
    /**
     * Ask for a design.
     *
     * @throws PageChangeRefused
     */
    public function store(Request $request, Workspace $workspace, Page $page, #[CurrentUser] User $user, PageGenerations $generations): JsonResponse
    {
        $this->authorizePage($workspace, $page);
        $request->validate(['prompt' => ['required', 'string', 'max:4000'], 'variant' => ['sometimes', Rule::in(['a', 'b'])], 'keep_theme' => ['sometimes', 'boolean']]);

        $generation = $generations->start($page, $user, $request->string('prompt')->toString(), $request->string('variant', 'a')->toString(), $request->boolean('keep_theme', true));

        return ApiResponse::success(['generation' => PageGenerationResource::make($generation)], 'Designing your page…', 202);
    }

    /** Read one. */
    public function show(Workspace $workspace, Page $page, PageGeneration $generation): JsonResponse
    {
        $this->authorizePage($workspace, $page);
        abort_if($generation->page_id !== $page->id, 404);

        return ApiResponse::success(['generation' => PageGenerationResource::make($generation)]);
    }

    /** Check the member manages pages and the page is the workspace's. */
    private function authorizePage(Workspace $workspace, Page $page): void
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($page->workspace_id !== $workspace->id, 404);
    }
}
