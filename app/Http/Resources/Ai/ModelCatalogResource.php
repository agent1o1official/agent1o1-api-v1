<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Models\Ai\ModelCatalog;
use App\Models\Ai\ModelRoute;
use App\Services\Ai\Catalog\ModelCatalogResolver;
use App\Services\Ai\Usage\CreditMeter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show a catalogue model to the model picker, with whether the platform can run it and what a typical message costs.
 *
 * @mixin ModelCatalog
 */
final class ModelCatalogResource extends JsonResource
{
    /**
     * Transform the resource into an array; routes must be loaded with only the enabled ones.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $serving = $this->routes->first(fn (ModelRoute $route): bool => ModelCatalogResolver::providerIsConfigured($route->execution_provider));

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'display_name' => $this->display_name,
            'brand' => $this->brand,
            'description' => $this->description,
            'strengths' => $this->strengths ?? [],
            'speed' => $this->speed?->value,
            'cost_tier' => $this->cost_tier,
            'capabilities' => $this->capabilities,
            'retires_at' => $this->retires_at,
            'replacement_slug' => $this->replacement_slug,
            'is_available' => $serving !== null,
            'credits_per_message' => $serving === null ? null : resolve(CreditMeter::class)->estimateMessage($serving->execution_provider, $serving->execution_model_id),
            'required_plan' => $this->minPlan === null ? null : ['slug' => $this->minPlan->slug, 'name' => $this->minPlan->name],
        ];
    }
}
