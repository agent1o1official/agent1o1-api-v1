<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Templates;

use App\Actions\Templates\CreateTemplate;
use App\Actions\Templates\DeleteTemplate;
use App\Enums\Auth\JobRole;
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

    private const int MAX_PER_PAGE = 100;

    /** List them: those for a job role first (marked recommended), then featured; by one or more types, category or a search; with their content when asked, to draw their previews. */
    public function index(Request $request, Workspace $workspace): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateView]);
        $request->validate(['type' => ['sometimes'], 'type.*' => [Rule::enum(TemplateType::class)], 'category' => ['sometimes', 'string', 'max:60'], 'search' => ['sometimes', 'string', 'max:120'], 'mine' => ['sometimes', 'boolean'], 'with_content' => ['sometimes', 'boolean'], 'role' => ['sometimes', Rule::enum(JobRole::class)], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE]]);
        $search = $request->string('search')->trim()->toString();
        $pattern = '%'.addcslashes($search, '\\%_').'%';
        $types = $this->types($request->input('type'));
        $recommended = $request->enum('role', JobRole::class)?->templateCategories() ?? [];

        $templates = Template::query()
            ->visibleTo($workspace)
            ->select('templates.*')
            ->when($recommended !== [], fn (Builder $query): Builder => $query->selectRaw('coalesce(category in ('.implode(',', array_fill(0, count($recommended), '?')).'), false) as is_recommended', $recommended)->orderByDesc('is_recommended'))
            ->when($request->boolean('mine'), fn (Builder $query): Builder => $query->where('workspace_id', $workspace->id))
            ->when($types !== [], fn (Builder $query): Builder => $query->whereIn('type', $types))
            ->when($request->filled('category'), fn (Builder $query): Builder => $query->where('category', $request->string('category')->toString()))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $query): Builder => $query->whereLike('name', $pattern)->orWhereLike('description', $pattern)->orWhereLike('category', $pattern)))
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($request->integer('per_page', self::PER_PAGE));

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
    public function destroy(Workspace $workspace, Template $template, DeleteTemplate $delete): Response
    {
        $this->authorizeOwn($workspace, $template);

        $delete->handle($template);

        return ApiResponse::noContent();
    }

    /** Check the member manages templates and it is the workspace's own, not the platform's. */
    private function authorizeOwn(Workspace $workspace, Template $template): void
    {
        Gate::authorize('perform', [$workspace, Permission::TemplateManage]);
        abort_if($template->workspace_id !== $workspace->id, 404);
    }

    /**
     * Get the types asked for, as one value, a comma list or an array.
     *
     * @return list<string>
     */
    private function types(mixed $value): array
    {
        $values = is_array($value) ? $value : (is_string($value) && $value !== '' ? explode(',', $value) : []);

        return array_values(array_filter(array_map(fn (mixed $type): ?string => is_string($type) ? TemplateType::tryFrom(trim($type))?->value : null, $values)));
    }
}
