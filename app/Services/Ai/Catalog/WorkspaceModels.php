<?php

declare(strict_types=1);

namespace App\Services\Ai\Catalog;

use App\Exceptions\Ai\ModelUnavailable;
use App\Models\Ai\ModelCatalog;
use App\Models\Ai\WorkspaceModelSettings;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;

/**
 * Which models a workspace may use: the ones it offers, and the ones its plan includes.
 *
 * A model's plan is its own minimum, or the minimum for its cost tier in config('billing.model_access').
 */
final class WorkspaceModels
{
    /** Get the workspace's default model, when it is set, offered and on its plan. */
    public function default(string $workspaceId): ?ModelCatalog
    {
        $id = WorkspaceModelSettings::forWorkspace($workspaceId)->default_model_catalog_id;

        return $id === null || ! $this->allows($workspaceId, $id) ? null : ModelCatalog::query()->whereKey($id)->where('is_active', true)->where('is_internal', false)->first();
    }

    /** Get a model people can pick, when the workspace offers it and its plan includes it. */
    public function offered(string $workspaceId, string $modelCatalogId): ?ModelCatalog
    {
        $model = ModelCatalog::query()->whereKey($modelCatalogId)->where('is_active', true)->where('is_internal', false)->first();

        return $model instanceof ModelCatalog && ! $model->isRetired() && $this->allows($workspaceId, $model->id) ? $model : null;
    }

    /** Determine whether the workspace offers a model and its plan includes it. */
    public function allows(string $workspaceId, string $modelCatalogId): bool
    {
        $model = ModelCatalog::query()->with('minPlan')->find($modelCatalogId);

        return WorkspaceModelSettings::forWorkspace($workspaceId)->allows($modelCatalogId)
            && ($model === null || $this->planAllows($this->planFor($workspaceId), $model));
    }

    /** Determine whether a plan includes a model; no plan means the free one. */
    public function planAllows(?Plan $plan, ModelCatalog $model): bool
    {
        $minimum = $this->requiredPlanFor($model);

        return ! $minimum instanceof Plan || ($plan?->reaches($minimum) ?? $minimum->credits_monthly <= 0);
    }

    /**
     * Refuse a model the workspace's plan doesn't include; internal models are always allowed.
     *
     * @throws ModelUnavailable
     */
    public function ensurePlanAllows(string $workspaceId, ModelCatalog $model): void
    {
        if ($model->is_internal) {
            return;
        }

        $required = $this->requiredPlanFor($model);

        if ($required instanceof Plan && ! $this->planAllows($this->planFor($workspaceId), $model)) {
            throw ModelUnavailable::notOnPlan($model, $required);
        }
    }

    /** Get the cheapest plan that includes a model, or null when every plan does. */
    public function requiredPlanFor(ModelCatalog $model): ?Plan
    {
        if ($model->minPlan !== null) {
            return $model->minPlan;
        }

        $slug = config("billing.model_access.min_plan_by_cost_tier.{$model->cost_tier}");

        return is_string($slug) && $slug !== '' ? once(fn (): ?Plan => Plan::query()->where('slug', $slug)->first()) : null;
    }

    /** Get the workspace's current plan. */
    public function planFor(string $workspaceId): ?Plan
    {
        return Workspace::query()->find($workspaceId)?->currentPlan();
    }
}
