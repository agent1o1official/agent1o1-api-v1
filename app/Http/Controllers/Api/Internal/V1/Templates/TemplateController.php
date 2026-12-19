<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\CreateTemplate;
use App\Enums\Templates\TemplateType;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Templates\CreateTemplateRequest;
use App\Http\Requests\Templates\TemplateDetailsRequest;
use App\Http\Resources\Templates\TemplateResource;
use App\Http\Responses\ApiResponse;
use App\Models\Auth\User;
use App\Models\Templates\Template;
use App\Models\Workspaces\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The template catalogue: the workspace's own templates and the platform's together, and writing, changing or deleting the workspace's own. */
final class TemplateController extends Controller
{
    private const int PER_PAGE = 24;

    /** List them, featured first, by type, category or a search. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        $request->validate(['type' => ['sometimes', Rule::enum(TemplateType::class)], 'category' => ['sometimes', 'string', 'max:60'], 'search' => ['sometimes', 'string', 'max:120'], 'mine' => ['sometimes', 'boolean']]);
        $search = $request->string('search')->trim()->toString();

        $templates = Template::query()
            ->visibleTo($workspace)
            ->when($request->boolean('mine'), fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id))
            ->when($request->filled('type'), fn (Builder $query): Builder => $query->where('type', $request->string('type')->toString()))
            ->when($request->filled('category'), fn (Builder $query): Builder => $query->where('category', $request->string('category')->toString()))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereLike('name', "%{$search}%")->orWhereLike('description', "%{$search}%")))
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);

        return ApiResponse::paginated(TemplateResource::collection($templates));
    }

    /** Write a Playbook or agent template from scratch. */
    public function store(CreateTemplateRequest $request, Workspace $workspace, #[CurrentUser] User $user, CreateTemplate $create): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);

        $template = $create->handle($workspace->id, $user, TemplateType::from($request->string('type')->toString()), $request->string('name')->toString(), $request->content(), $request->details());

        return ApiResponse::created(['template' => TemplateResource::make($template)], 'Template created.');
    }

    /** Read one, with its content. */
    public function show(Workspace $workspace, Template $template): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        abort_unless($template->isVisibleTo($workspace), 404);

        return ApiResponse::success(['template' => TemplateResource::make($template)]);
    }

    /** Rename or re-describe one of the workspace's own. */
    public function update(TemplateDetailsRequest $request, Workspace $workspace, Template $template): JsonResponse
    {
        $this->authorizeOwn($workspace, $template);

        $template->update(array_filter($request->details(), fn (mixed $value, string $key): bool => $key !== 'name' || filled($value), ARRAY_FILTER_USE_BOTH));

        return ApiResponse::success(['template' => TemplateResource::make($template)], 'Saved.');
    }

    /** Delete one of the workspace's own. */
    public function destroy(Workspace $workspace, Template $template): Response
    {
        $this->authorizeOwn($workspace, $template);

        $template->delete();

        return ApiResponse::noContent();
    }

    /** Check the member manages templates and it is the workspace's own, not the platform's. */
    private function authorizeOwn(Workspace $workspace, Template $template): void
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($template->workspace_id !== $workspace->id, 404);
    }
}
