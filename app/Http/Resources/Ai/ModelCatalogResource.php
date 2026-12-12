<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Models\Ai\ModelCatalog;
use App\Services\Ai\Catalog\WorkspaceModelView;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * Show a catalogue model to the model picker, as the workspace's member sees it, or as the platform does.
 *
 * @mixin ModelCatalog
 */
final class ModelCatalogResource extends JsonResource
{
    private ?WorkspaceModelView $view = null;

    /** Describe it through a member's view. */
    public function withView(WorkspaceModelView $view): self
    {
        $this->view = $view;

        return $this;
    }

    /**
     * Transform the resource into an array; routes must be loaded with only the enabled ones.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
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
            ...($this->view ?? WorkspaceModelView::platform())->describe($this->catalogModel()),
        ];
    }

    /** Get the catalogue model. */
    private function catalogModel(): ModelCatalog
    {
        return $this->resource instanceof ModelCatalog ? $this->resource : throw new LogicException('ModelCatalogResource needs a catalogue model.');
    }
}
