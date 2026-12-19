<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Orb;

use App\Enums\Ai\ModelEffort;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Auth\User;
use App\Models\Orb\OrbSettings;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModels;
use App\Services\Ai\Catalog\WorkspaceModelView;
use App\Services\Ai\Routing\SourceId;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Choose the model Orb runs on for a member, where it runs, and how much thought it puts in. */
final class ModelSettingsController extends Controller
{
    public function __construct(private readonly WorkspaceModels $models) {}

    /** Show the choice, and the models to choose from with the efforts each has. */
    public function show(Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);

        return ApiResponse::success($this->state($workspace, $user));
    }

    /** Save it; no model means the workspace's default. */
    public function update(Request $request, Workspace $workspace, #[CurrentUser] User $user): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::AssistantUse]);
        $request->validate([
            'model_catalog_id' => ['present', 'nullable', 'uuid'],
            'effort' => ['nullable', Rule::enum(ModelEffort::class)],
            'model_source' => ['sometimes', 'nullable', 'array:source,strict'],
            'model_source.source' => ['required_with:model_source', 'string', 'max:80'],
            'model_source.strict' => ['sometimes', 'boolean:strict'],
        ]);
        $model = $request->filled('model_catalog_id') ? $this->models->offered($workspace->id, $request->string('model_catalog_id')->toString()) : null;

        if ($request->filled('model_catalog_id') && ! $model instanceof ModelCatalog) {
            throw ValidationException::withMessages(['model_catalog_id' => 'This workspace can\'t use that model.']);
        }

        $effort = $request->enum('effort', ModelEffort::class);

        if ($effort !== null && ! in_array($effort, ($model ?? $this->models->default($workspace->id))?->efforts() ?? [], true)) {
            throw ValidationException::withMessages(['effort' => 'That model has no effort setting.']);
        }

        $source = $request->filled('model_source.source') ? $request->string('model_source.source')->toString() : null;
        $chosen = $model ?? $this->models->default($workspace->id);

        if ($source !== null && $source !== SourceId::AUTOMATIC && ! $this->offersSource($workspace, $user, $chosen, $source)) {
            throw ValidationException::withMessages(['model_source.source' => 'That model can\'t run there for you.']);
        }

        OrbSettings::query()->updateOrCreate(['workspace_id' => $workspace->id, 'user_id' => $user->id], [
            'model_catalog_id' => $model?->id,
            'effort' => $effort,
            'model_source' => $source === null || $source === SourceId::AUTOMATIC ? null : ['source' => $source, 'strict' => $request->boolean('model_source.strict')],
        ]);

        return ApiResponse::success($this->state($workspace, $user), 'Saved.');
    }

    /**
     * Get the choice and the choices.
     *
     * @return array<string, mixed>
     */
    private function state(Workspace $workspace, User $user): array
    {
        $settings = OrbSettings::for($workspace->id, $user->id);

        $chosen = ($settings->model_catalog_id === null ? null : $this->models->offered($workspace->id, $settings->model_catalog_id)) ?? $this->models->default($workspace->id);

        return [
            'model' => ['model_catalog_id' => $settings->model_catalog_id, 'effort' => $settings->effort?->value, 'model_source' => $settings->model_source ?? ['source' => SourceId::AUTOMATIC, 'strict' => false]],
            'sources' => $chosen instanceof ModelCatalog ? $this->sourcesFor($workspace, $user, $chosen) : [],
            'default_model_catalog_id' => $this->models->default($workspace->id)?->id,
            'models' => ModelCatalog::query()->with('minPlan')->where('is_active', true)->where('is_internal', false)->orderBy('sort_order')->get()
                ->filter(fn (ModelCatalog $model): bool => ! $model->isRetired() && $this->models->allows($workspace->id, $model->id))
                ->map(fn (ModelCatalog $model): array => ['id' => $model->id, 'name' => $model->display_name, 'speed' => $model->speed?->value, 'cost_tier' => $model->cost_tier, 'efforts' => array_column($model->efforts(), 'value')])->values()->all(),
        ];
    }

    /** Determine whether the member may run a model on a source: one of its offered, available sources. */
    private function offersSource(Workspace $workspace, User $user, ?ModelCatalog $model, string $source): bool
    {
        return $model instanceof ModelCatalog && array_any($this->sourcesFor($workspace, $user, $model), fn (array $offered): bool => $offered['id'] === $source && $offered['is_available']);
    }

    /**
     * Get the sources a member can pick for a model.
     *
     * @return list<array{id: string, kind: string, label: string, is_available: bool, unavailable_reason: ?string, credits_per_message: ?int}>
     */
    private function sourcesFor(Workspace $workspace, User $user, ModelCatalog $model): array
    {
        $model->loadMissing(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)]);

        return WorkspaceModelView::forMember($workspace->id, $user->id, canChooseSource: true)->sources($model);
    }
}
