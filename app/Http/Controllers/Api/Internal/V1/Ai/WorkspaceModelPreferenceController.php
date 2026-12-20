<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Internal\V1\Ai;

use App\Actions\Workspaces\RecordAuditEvent;
use App\Enums\Ai\ModelSourceKind;
use App\Enums\Workspaces\AuditAction;
use App\Enums\Workspaces\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ai\UpdateModelPreferenceRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceModelPreference;
use App\Models\Auth\User;
use App\Models\Workspaces\Workspace;
use App\Services\Ai\Catalog\WorkspaceModelView;
use App\Services\Ai\Routing\SourceId;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Choose where a workspace's calls to one model run. */
final class WorkspaceModelPreferenceController extends Controller
{
    /** Pick a source; it must be offered and available right now, and Automatic clears the choice. */
    public function update(UpdateModelPreferenceRequest $request, Workspace $workspace, string $modelCatalogId, #[CurrentUser] User $user, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        $model = ModelCatalog::query()->with(['routes' => fn (HasMany $query): HasMany => $query->where('is_enabled', true)])
            ->whereKey($modelCatalogId)->where('is_active', true)->where('is_internal', false)->first()
            ?? throw ValidationException::withMessages(['source' => 'This model is not offered.']);

        $id = $request->string('source')->toString();
        $source = array_find(WorkspaceModelView::forMember($workspace->id, $user->id, canChooseSource: true)->sources($model), fn (array $source): bool => $source['id'] === $id);

        if ($source === null || ! $source['is_available']) {
            throw ValidationException::withMessages(['source' => $source === null ? 'This source is not offered for this model.' : 'This source is not available right now.']);
        }

        $preference = SourceId::resolve($id, $model->routes, $request->boolean('strict')) ?? throw ValidationException::withMessages(['source' => 'This source is not offered for this model.']);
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

        $recordAuditEvent->handle($workspace, AuditAction::ModelSourceChanged, $model, ['model_catalog_id' => $model->id, 'source' => SourceId::forPreference($preference), 'strict' => ! $preference->isAutomatic() && $preference->strict]);

        return ApiResponse::success(['preference' => ['model_catalog_id' => $model->id, 'selected_source' => SourceId::forPreference($preference), 'strict' => ! $preference->isAutomatic() && $preference->strict]], 'Model source updated.');
    }

    /** Go back to Automatic. */
    public function destroy(Workspace $workspace, string $modelCatalogId, RecordAuditEvent $recordAuditEvent): JsonResponse
    {
        Gate::authorize('perform', [$workspace, Permission::WorkspaceUpdate]);

        $existing = WorkspaceModelPreference::query()->where('workspace_id', $workspace->id)->where('model_catalog_id', $modelCatalogId)->first();

        if ($existing !== null) {
            $existing->delete();
            $recordAuditEvent->handle($workspace, AuditAction::ModelSourceChanged, null, ['model_catalog_id' => $modelCatalogId, 'source' => SourceId::AUTOMATIC, 'strict' => false]);
        }

        return ApiResponse::success(['preference' => ['model_catalog_id' => $modelCatalogId, 'selected_source' => SourceId::AUTOMATIC, 'strict' => false]], 'Model source reset to Automatic.');
    }
}
