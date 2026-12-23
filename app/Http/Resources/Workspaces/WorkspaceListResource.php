<?php

declare(strict_types=1);

namespace App\Http\Resources\Workspaces;

use App\Enums\Billing\PlanLimit;
use App\Models\Billing\Plan;
use App\Models\Workspaces\Workspace;
use App\Services\Billing\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a workspace where people choose between theirs: with the plan it is on and how much is built in it.
 *
 * @mixin Workspace
 */
final class WorkspaceListResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $workspace = $this->resource;

        if (! $workspace instanceof Workspace) {
            return [];
        }

        $plan = $workspace->currentPlan();
        $limits = resolve(PlanLimits::class);

        return [
            ...new WorkspaceResource($workspace)->toArray($request),
            'plan' => $plan instanceof Plan ? ['name' => $plan->name, 'slug' => $plan->slug, 'is_default' => $plan->slug === config('billing.default_plan')] : null,
            'workflows_count' => $limits->usage($workspace, PlanLimit::Workflows),
            'agents_count' => $limits->usage($workspace, PlanLimit::Agents),
        ];
    }
}
