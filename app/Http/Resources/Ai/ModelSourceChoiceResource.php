<?php

declare(strict_types=1);

namespace App\Http\Resources\Ai;

use App\Data\Ai\ModelSourceChoice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Show where a workspace chose to run a model.
 *
 * @property ModelSourceChoice $resource
 */
final class ModelSourceChoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'model_catalog_id' => $this->resource->modelCatalogId,
            'selected_source' => $this->resource->source,
            'strict' => $this->resource->strict,
        ];
    }
}
