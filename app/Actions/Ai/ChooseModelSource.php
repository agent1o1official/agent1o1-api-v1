<?php

declare(strict_types=1);

namespace App\Actions\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Data\Ai\ModelSourceChoice;
use App\Enums\Ai\ModelSourceKind;
use App\Enums\Workspaces\AuditAction;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModelView;
use App\Services\Ai\Routing\SourceId;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

/** Choose where a workspace runs a model: a platform route, its own key, or Automatic. */
final readonly class ChooseModelSource
{
    public function __construct(private RecordAuditEvent $audit) {}

    /**
     * Choose a source; it must be offered and available right now, and Automatic clears the choice.
     *
     * @throws ValidationException
     */
    public function handle(Workspace $workspace, User $user, string $modelCatalogId, string $sourceId, bool $strict = false): ModelSourceChoice
    {
        $model = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])
            ->whereKey($modelCatalogId)->where('is_active', true)->where('is_internal', false)->first()
            ?? throw ValidationException::withMessages(['source' => 'This model is not offered.']);

        $source = array_find(WorkspaceModelView::forMember($workspace->id, $user->id, canChooseSource: true)->sources($model), fn (array $source): bool => $source['id'] === $sourceId);

        if ($source === null || ! $source['is_available']) {
            throw ValidationException::withMessages(['source' => $source === null ? 'This source is not offered for this model.' : 'This source is not available right now.']);
        }

        $preference = SourceId::resolve($sourceId, $model->routes, $strict) ?? throw ValidationException::withMessages(['source' => 'This source is not offered for this model.']);
        $existing = WorkspaceModelPreference::query()->where('workspace_id', $workspace->id)->where('model_catalog_id', $model->id)->first();

        if ($preference->isAutomatic()) {
            $existing?->delete();
        } else {
            ($existing ?? new WorkspaceModelPreference(['workspace_id' => $workspace->id, 'model_catalog_id' => $model->id]))->fill([
                'model_route_id' => $preference->kind === ModelSourceKind::Platform ? $preference->routeId : null,
                'own_key_provider' => $preference->kind === ModelSourceKind::OwnKey ? $preference->provider : null,
                'strict' => $preference->strict,
                'set_by' => $user->id,
            ])->save();
        }

        $choice = new ModelSourceChoice($model->id, SourceId::forPreference($preference), ! $preference->isAutomatic() && $preference->strict);
        $this->audit->handle($workspace, AuditAction::ModelSourceChanged, $model, ['model_catalog_id' => $choice->modelCatalogId, 'source' => $choice->source, 'strict' => $choice->strict]);

        return $choice;
    }
}
