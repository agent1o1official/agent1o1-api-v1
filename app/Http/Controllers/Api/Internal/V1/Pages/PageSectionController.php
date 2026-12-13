<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Pages;

use App\Enums\Pages\PageBlockType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Pages\PageSection;
use App\Models\Workspaces\Workspace;
use App\Services\Integrations\Nodes\Cast;
use App\Services\Pages\PageSchema;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Blocks saved to reuse across a workspace's pages, kept in the same shape a page keeps them. */
final class PageSectionController extends Controller
{
    /** List them, newest change first. */
    public function index(Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageView]);

        return ApiResponse::success(['sections' => PageSection::query()->where('workspace_id', $workspace->id)->latest('updated_at')->get()->map($this->present(...))]);
    }

    /** Save a block. */
    public function store(Request $request, Workspace $workspace, #[CurrentUser] User $user, PageSchema $schema): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        $request->validate(['name' => ['required', 'string', 'max:120'], 'block' => ['required', 'array'], 'block.type' => ['required', Rule::enum(PageBlockType::class)]]);

        $section = PageSection::query()->create(['workspace_id' => $workspace->id, 'created_by' => $user->id, 'name' => $request->string('name')->toString(), 'block' => $this->normalized($schema, Cast::array($request->input('block')))]);

        return ApiResponse::created(['section' => $this->present($section)], 'Section saved.');
    }

    /** Rename one, or replace its block. */
    public function update(Request $request, Workspace $workspace, PageSection $section, PageSchema $schema): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($section->workspace_id !== $workspace->id, 404);
        $request->validate(['name' => ['sometimes', 'string', 'max:120'], 'block' => ['sometimes', 'array'], 'block.type' => ['required_with:block', Rule::enum(PageBlockType::class)]]);

        if ($request->has('name')) {
            $section->name = $request->string('name')->toString();
        }

        if ($request->has('block')) {
            $section->block = $this->normalized($schema, Cast::array($request->input('block')));
        }

        $section->save();

        return ApiResponse::success(['section' => $this->present($section)], 'Saved.');
    }

    /** Delete one. */
    public function destroy(Workspace $workspace, PageSection $section): Response
    {
        Gate::authorize('perform', [$workspace, Permission::PageManage]);
        abort_if($section->workspace_id !== $workspace->id, 404);

        $section->delete();

        return ApiResponse::noContent();
    }

    /**
     * Shape a block the way a page would keep it at the top level.
     *
     * @param  array<string, mixed>  $block
     *
     * @return array<string, mixed>
     */
    private function normalized(PageSchema $schema, array $block): array
    {
        $blocks = $schema->normalize(['blocks' => [$block]])['blocks'];

        abort_if($blocks === [], 422, 'That block can\'t sit at the top of a page.');

        return $blocks[0];
    }

    /**
     * Get a section as shown.
     *
     * @return array<string, mixed>
     */
    private function present(PageSection $section): array
    {
        return ['id' => $section->id, 'name' => $section->name, 'block' => $section->block, 'updated_at' => $section->updated_at];
    }
}
